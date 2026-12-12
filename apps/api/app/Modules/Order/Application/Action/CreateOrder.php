<?php

declare(strict_types=1);

namespace App\Modules\Order\Application\Action;

use App\Modules\Menu\Application\Contract\ManagesMenuPortions;
use App\Modules\Order\Application\DTO\CreateOrderInput;
use App\Modules\Order\Application\DTO\CreateOrderResult;
use App\Modules\Order\Application\PriceOrderLines;
use App\Modules\Order\Domain\Enum\OrderStatus;
use App\Modules\Order\Domain\ValueObject\OrderContact;
use App\Modules\Order\Domain\ValueObject\OrderTotals;
use App\Modules\Order\Infrastructure\Persistence\Model\Order as OrderModel;
use App\Modules\Order\Infrastructure\Persistence\Model\OrderItem as OrderItemModel;
use App\Modules\Order\Infrastructure\Persistence\Model\OrderItemModifier as OrderItemModifierModel;
use App\Modules\Order\Infrastructure\Persistence\Model\OrderStatusChange as OrderStatusChangeModel;
use App\Modules\Payment\Application\Action\GenerateBankTransferInstructions;
use App\Modules\Payment\Application\Action\InitiatePayment;
use App\Modules\Payment\Domain\Contract\PaymentMethodRepository;
use App\Modules\Payment\Domain\Enum\PaymentMethod;
use App\Modules\Pricing\Application\Action\ApplyCoupon;
use App\Modules\Store\Application\StoreContext;
use App\Shared\Application\Contract\RecordsDomainEvents;
use App\Shared\Application\Outbox\OutboxMessage;
use App\Shared\Domain\Exception\BusinessRuleViolation;
use App\Shared\Presentation\Http\ErrorCode;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Checkout: the only place a cart turns into an order.
 *
 * Every line is repriced against the live menu, never trusted from the
 * client (CLAUDE.md section 6) - the same `GET /menus/today` composition the
 * storefront itself reads from, so what a customer saw and what they are
 * charged can never quietly disagree. `expected_total_amount` is a consent
 * check on top of that, not a second source of truth: a mismatch means the
 * client's idea of the price is stale, and checkout refuses rather than
 * charging a number the customer never agreed to.
 *
 * Today's portions are counted down in the same transaction that writes the
 * order, under a row lock on the menu item, so the last portion goes to one
 * customer and the other is refused with OUT_OF_STOCK. Each line records how
 * many it took, which is what {@see ReleaseOrderPortions} hands back if the
 * order is cancelled or expires. There is no separate reservation with a
 * timeout: a pending bank transfer holds its portions until it is paid or
 * expires, which is the reservation policy CLAUDE.md section 15 leaves open
 * and this keeps the simplest correct reading of.
 *
 * A basket holding a dish sold to order carries a collection date instead of
 * portions: the menu says how many days' notice it needs, and
 * {@see self::collectionTime()} refuses anything sooner, read in the store's
 * own timezone. Such a basket can hold nothing off today's tray - that is
 * {@see PriceOrderLines} - so an order is
 * either today's or a preorder, never half of each.
 *
 * What this slice deliberately does not do, and why:
 *   - No persisted Cart. The designed contract is cart-based
 *     (`POST /carts` -> `POST /carts/{cart}/items` -> `POST /orders`), but no
 *     Cart module exists; this accepts line items directly, which is the
 *     smallest complete vertical slice that still reuses every other piece
 *     of the designed checkout (idempotency, revalidation, snapshots,
 *     guest access, VietQR). `docs/api/openapi.yaml`'s `CreateOrderRequest`
 *     is written to match.
 */
final readonly class CreateOrder
{
    public function __construct(
        private PriceOrderLines $priceLines,
        private ApplyCoupon $coupons,
        private PaymentMethodRepository $paymentMethods,
        private InitiatePayment $initiatePayment,
        private GenerateBankTransferInstructions $generateBankTransferInstructions,
        private ManagesMenuPortions $portions,
        private StoreContext $storeContext,
        private RecordsDomainEvents $events,
    ) {}

    public function handle(string $storeId, CreateOrderInput $input, ?string $customerId): CreateOrderResult
    {
        $this->assertPaymentMethodEnabled($storeId, $input->paymentMethod);

        $priced = $this->priceLines->handle($storeId, $input->items);
        $lines = $priced->lines;
        $scheduledAt = $this->collectionTime($input, $priced->noticeDays);

        $contact = OrderContact::create($input->contactName, $input->contactPhone, $input->contactEmail);
        $now = CarbonImmutable::now();
        $status = $input->paymentMethod === PaymentMethod::Cash ? OrderStatus::Placed : OrderStatus::PendingPayment;
        $orderCode = $this->nextOrderCode($now);

        return DB::transaction(function () use (
            $storeId,
            $input,
            $contact,
            $lines,
            $scheduledAt,
            $status,
            $orderCode,
            $now,
            $customerId,
        ): CreateOrderResult {
            // Priced in here because claiming a code locks its row until the
            // order that uses it is committed.
            $coupon = $input->couponCode === null || trim($input->couponCode) === ''
                ? null
                : $this->coupons->claim($storeId, $input->couponCode, OrderTotals::fromLines($lines)->subtotal);
            $totals = OrderTotals::fromLines($lines, $coupon?->discount);

            $this->assertPriceWasAgreed($input, $totals);

            if ($input->paymentMethod === PaymentMethod::BankTransfer && $totals->total->isZero()) {
                throw new BusinessRuleViolation(
                    ErrorCode::ValidationFailed,
                    'There is nothing to transfer for a free order',
                    [['field' => 'payment_method', 'message' => 'Đơn 0đ không cần chuyển khoản, vui lòng chọn tiền mặt.']],
                );
            }

            $taken = $this->portions->take($storeId, $this->portionsWanted($input));

            $guestAccessToken = $customerId === null ? Str::random(40) : null;

            /** @var OrderModel $order */
            $order = OrderModel::query()->create([
                'store_id' => $storeId,
                'order_code' => $orderCode,
                'customer_id' => $customerId,
                'contact_name' => $contact->name,
                'contact_phone' => $contact->phone,
                'contact_email' => $contact->email,
                'status' => $status->value,
                'fulfillment_type' => $input->fulfillmentType->value,
                'scheduled_at' => $scheduledAt,
                'delivery_address_line' => $input->deliveryAddressLine,
                'note' => $input->note,
                'subtotal_amount' => $totals->subtotal->amount,
                'discount_amount' => $totals->discount->amount,
                'delivery_fee_amount' => $totals->deliveryFee->amount,
                'tax_amount' => $totals->tax->amount,
                'total_amount' => $totals->total->amount,
                'currency' => 'VND',
                'placed_at' => $status === OrderStatus::Placed ? $now : null,
            ]);

            if ($guestAccessToken !== null) {
                $order->forceFill([
                    'guest_access_token_hash' => hash('sha256', $guestAccessToken),
                ])->save();
            }

            foreach ($lines as $sortOrder => $line) {
                /** @var OrderItemModel $item */
                $item = OrderItemModel::query()->create([
                    'store_id' => $storeId,
                    'order_id' => $order->id,
                    'product_id' => $line->productId,
                    'product_variant_id' => $line->variantId,
                    'menu_item_id' => $input->items[$sortOrder]->menuItemId,
                    'product_name' => $line->productName,
                    'variant_name' => $line->variantName,
                    'quantity' => $line->quantity,
                    // What this line took off today's count - zero for an
                    // uncounted item - so a cancellation returns exactly that.
                    'portions_taken' => isset($taken[$input->items[$sortOrder]->menuItemId]) ? $line->quantity : 0,
                    'unit_price_amount' => $line->unitPrice->amount,
                    // The cost snapshot beside the price snapshot. Null when
                    // the shop has not recorded it; never zero.
                    'unit_cost_amount' => $line->unitCost?->amount,
                    'modifiers_total_amount' => $line->modifiersTotal->amount,
                    'line_total_amount' => $line->lineTotal->amount,
                    'currency' => 'VND',
                    'note' => $line->note,
                    'sort_order' => $sortOrder,
                ]);

                /*
                 * The toppings, snapshotted beside the line that sold them.
                 *
                 * Written here rather than left to a relation save, because
                 * the names and amounts are the ones `PriceOrderLines` read
                 * from the server's own data a moment ago - not whatever the
                 * catalogue says by the time anybody reads this order back.
                 */
                foreach ($line->modifiers as $modifier) {
                    OrderItemModifierModel::query()->create([
                        'store_id' => $storeId,
                        'order_item_id' => $item->id,
                        'modifier_group_id' => $modifier->groupId,
                        'modifier_option_id' => $modifier->optionId,
                        'group_name' => $modifier->groupName,
                        'option_name' => $modifier->optionName,
                        'unit_price_amount' => $modifier->unitPrice->amount,
                        // Null stays null: an unknown cost written as zero
                        // would report this topping as pure profit.
                        'unit_cost_amount' => $modifier->unitCost?->amount,
                        'currency' => 'VND',
                        'sort_order' => $modifier->sortOrder,
                    ]);
                }
            }

            if ($coupon !== null) {
                $this->coupons->redeem($storeId, $coupon, (string) $order->id);
            }

            OrderStatusChangeModel::query()->create([
                'store_id' => $storeId,
                'order_id' => $order->id,
                'from_status' => null,
                'to_status' => $status->value,
                // The customer placed it; a staff decision has an actor,
                // placing an order does not (CLAUDE.md section 6).
                'actor_id' => null,
                'reason' => null,
                'created_at' => $now,
            ]);

            $paymentId = $this->initiatePayment->handle(
                $storeId,
                (string) $order->id,
                $orderCode,
                $contact->name,
                $input->paymentMethod,
                $totals->total,
                $input->paymentMethod === PaymentMethod::BankTransfer
                    ? $now->addMinutes((int) config('commerce.bank_transfer.expiry_minutes', 30))
                    : null,
            );

            if ($input->paymentMethod === PaymentMethod::BankTransfer) {
                // Throws (and rolls back everything above) when the store has
                // no bank account configured - a configuration gap, not a
                // half-created order left for a customer to find.
                $this->generateBankTransferInstructions->handle($storeId, $paymentId, $orderCode, $totals->total);
            }

            $this->events->record(OutboxMessage::for('order', (string) $order->id, 'order.created', [
                'order_id' => (string) $order->id,
                'order_code' => $orderCode,
                'store_id' => $storeId,
                'total_amount' => $totals->total->amount,
                'payment_method' => $input->paymentMethod->value,
                'fulfillment_type' => $input->fulfillmentType->value,
            ]));

            return new CreateOrderResult((string) $order->id, $orderCode, $guestAccessToken);
        });
    }

    /**
     * Portions wanted per menu item. The same dish can appear on two lines, and
     * the count has to be checked against their sum, not each line alone.
     *
     * @return array<string, int>
     */
    private function portionsWanted(CreateOrderInput $input): array
    {
        $wanted = [];

        foreach ($input->items as $line) {
            $wanted[$line->menuItemId] = ($wanted[$line->menuItemId] ?? 0) + $line->quantity;
        }

        return $wanted;
    }

    /**
     * The collection time to store, after checking the notice the menu asks for.
     *
     * Read in the store's own timezone, never the server's (CLAUDE.md section
     * 6): "two days from today" is two days from the shop's today, and
     * `collection_date` is a day in the shop's calendar rather than an instant.
     * A basket off today's tray keeps whatever the customer asked for,
     * including nothing at all. A basket needing notice must name a day, stored
     * as the store's midnight on it - the shop's opening hours decide the hour,
     * and inventing one here would promise a time nobody agreed to.
     *
     * Returned in UTC, because that is what the column holds (CLAUDE.md section
     * 6) and because Eloquent writes whatever wall clock it is handed without
     * converting: a Carbon still carrying +07:00 would be stored as if it were
     * UTC, seven hours adrift, which for a store west of UTC moves the
     * collection to the wrong day.
     */
    private function collectionTime(CreateOrderInput $input, int $noticeDays): ?DateTimeImmutable
    {
        $timezone = $this->storeContext->timezone();

        // A named day is read in the store's calendar; an instant keeps the
        // instant it is, only read in the store's timezone from here on.
        $asked = match (true) {
            $input->collectionDate !== null => CarbonImmutable::parse($input->collectionDate, $timezone)->startOfDay(),
            $input->scheduledAt !== null => CarbonImmutable::instance($input->scheduledAt)->setTimezone($timezone),
            default => null,
        };

        if ($noticeDays === 0) {
            return $asked?->utc()->toDateTimeImmutable();
        }

        $earliest = CarbonImmutable::now($timezone)->startOfDay()->addDays($noticeDays);

        if ($asked === null) {
            throw new BusinessRuleViolation(
                ErrorCode::ValidationFailed,
                'A preordered dish needs a collection date',
                [[
                    'field' => 'collection_date',
                    'message' => sprintf(
                        'Đơn đặt trước cần chọn ngày nhận, sớm nhất là %s.',
                        $earliest->format('d/m/Y'),
                    ),
                ]],
            );
        }

        $chosen = $asked->startOfDay();

        if ($chosen->lessThan($earliest)) {
            throw new BusinessRuleViolation(
                ErrorCode::ValidationFailed,
                'The collection date is sooner than the dish can be made',
                [[
                    'field' => 'collection_date',
                    'message' => sprintf(
                        'Món trong đơn cần đặt trước %d ngày, ngày nhận sớm nhất là %s.',
                        $noticeDays,
                        $earliest->format('d/m/Y'),
                    ),
                ]],
            );
        }

        return $chosen->utc()->toDateTimeImmutable();
    }

    /** Against the total after any discount: that is the number the customer was shown. */
    private function assertPriceWasAgreed(CreateOrderInput $input, OrderTotals $totals): void
    {
        if ($input->expectedTotalAmount === null || $input->expectedTotalAmount->equals($totals->total)) {
            return;
        }

        throw new BusinessRuleViolation(
            ErrorCode::PriceChanged,
            'The order total has changed since it was last shown',
            [[
                'field' => 'expected_total_amount',
                'message' => 'Giá đơn hàng đã thay đổi, vui lòng kiểm tra lại giỏ hàng.',
            ]],
        );
    }

    private function assertPaymentMethodEnabled(string $storeId, PaymentMethod $method): void
    {
        $enabled = $this->paymentMethods->forStore($storeId)[$method->value] ?? false;

        if (! $enabled) {
            throw new BusinessRuleViolation(
                ErrorCode::ValidationFailed,
                sprintf('Payment method %s is not enabled for this store', $method->value),
                [['field' => 'payment_method', 'message' => 'Phương thức thanh toán này hiện không khả dụng.']],
            );
        }
    }

    /**
     * `SCP-20261123-4821`: the format `docs/api/openapi.yaml` documents.
     *
     * A random four-digit suffix rather than a count, so two checkouts
     * arriving in the same instant do not both compute "next" from the same
     * stale count - the same bounded-retry-on-collision shape
     * `GenerateBankTransferInstructions::uniqueReference()` already uses for
     * the same reason, one call site over in Payment.
     */
    private function nextOrderCode(CarbonImmutable $at): string
    {
        $prefix = (string) config('commerce.order.code_prefix', 'SCP');
        $datePart = $at->format('Ymd');

        for ($attempt = 0; $attempt < 8; $attempt++) {
            $candidate = sprintf('%s-%s-%04d', $prefix, $datePart, random_int(0, 9999));

            if (! OrderModel::query()->where('order_code', $candidate)->exists()) {
                return $candidate;
            }
        }

        throw new BusinessRuleViolation(
            ErrorCode::InternalError,
            'Could not generate a unique order code after several attempts',
        );
    }
}
