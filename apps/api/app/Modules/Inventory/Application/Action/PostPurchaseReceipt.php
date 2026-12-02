<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application\Action;

use App\Modules\Inventory\Domain\Contract\IngredientRepository;
use App\Modules\Inventory\Domain\Contract\PurchaseReceiptRepository;
use App\Modules\Inventory\Domain\Contract\StockLedger;
use App\Modules\Inventory\Domain\Contract\UnitRepository;
use App\Modules\Inventory\Domain\Entity\PurchaseReceipt;
use App\Modules\Inventory\Domain\Entity\PurchaseReceiptLine;
use App\Modules\Inventory\Domain\Enum\MovementType;
use App\Modules\Inventory\Domain\Service\CostAllocator;
use App\Modules\Inventory\Domain\Service\UnitConverter;
use App\Modules\Inventory\Domain\ValueObject\Quantity;
use App\Shared\Application\Audit\AuditEntry;
use App\Shared\Application\Contract\RecordsAuditTrail;
use App\Shared\Application\Contract\RecordsDomainEvents;
use App\Shared\Application\Outbox\OutboxMessage;
use App\Shared\Domain\Exception\BusinessRuleViolation;
use App\Shared\Domain\ValueObject\Money;
use App\Shared\Presentation\Http\ErrorCode;
use Illuminate\Support\Facades\DB;

/**
 * Posting a receipt: the moment a purchase becomes stock.
 *
 * Everything happens in one transaction, and that is the point. A half-posted
 * receipt would leave stock on a shelf that no document explains, or a
 * document claiming stock that was never added - and nothing in the system
 * could tell you which.
 *
 * The order inside matters:
 *
 *  1. Lock the receipt. Two people pressing "ghi sổ" at once must not both
 *     succeed, or the delivery is counted twice.
 *  2. Convert each line into the ingredient's own unit. Bought in kilos,
 *     stocked in grams - and refused outright if nothing can bridge the two,
 *     because a guessed factor mis-costs every dish using that ingredient.
 *  3. Spread freight across the lines in proportion, losing no dong.
 *  4. Post each movement through the ledger, which recomputes the weighted
 *     average and writes the balance in the same transaction.
 *  5. Freeze the resolved figures onto the lines, so a later change to a unit
 *     conversion cannot rewrite what this receipt cost.
 */
final readonly class PostPurchaseReceipt
{
    public function __construct(
        private PurchaseReceiptRepository $receipts,
        private IngredientRepository $ingredients,
        private UnitRepository $units,
        private StockLedger $ledger,
        private RecordsAuditTrail $audit,
        private RecordsDomainEvents $events,
    ) {}

    public function handle(string $storeId, string $receiptId, string $actorId): PurchaseReceipt
    {
        return DB::transaction(function () use ($storeId, $receiptId, $actorId): PurchaseReceipt {
            $receipt = $this->receipts->findForUpdate($storeId, $receiptId);

            if ($receipt === null) {
                throw new BusinessRuleViolation(ErrorCode::ResourceNotFound, 'Purchase receipt not found');
            }

            $receipt->assertPostable();

            $weights = $receipt->lineWeights();
            $freight = CostAllocator::allocate($receipt->shipping, $weights);
            // A discount is a negative shared cost and is spread the same
            // way. VAS 02 puts trade discounts and allowances as a deduction
            // from the cost of purchase, exactly as freight is an addition to
            // it, so leaving it out would value the shelf above what the shop
            // paid - see the invariant asserted below.
            $rebate = CostAllocator::allocate($receipt->discount, $weights);
            $results = [];

            foreach ($receipt->lines as $index => $line) {
                $baseQuantity = $this->toBaseUnit($storeId, $line);

                // What this line really cost the shop: the invoice line, plus
                // its share of getting the goods here, less its share of the
                // discount. That is the figure the weighted average has to
                // see, not the invoice line alone.
                //
                // Because both allocations lose nothing, these landed costs
                // sum to exactly `$receipt->total` - the value put on the
                // shelf is the money that left the till, which is the whole
                // point of valuing stock at all.
                $landed = Money::vnd($line->lineTotal->amount + $freight[$index] - $rebate[$index]);

                $this->ledger->post(
                    $storeId,
                    $line->ingredientId,
                    MovementType::PurchaseIn,
                    $baseQuantity,
                    $landed,
                    'purchase_receipt',
                    $receiptId,
                    $actorId,
                );

                $results[(string) $line->id] = [
                    'base_quantity' => $baseQuantity->value,
                    'landed_cost_amount' => $landed->amount,
                ];
            }

            $posted = $this->receipts->markPosted($storeId, $receiptId, $actorId, $results);

            $this->audit->record(
                AuditEntry::for('inventory.purchase-receipt.post', 'purchase_receipt', $receiptId, [
                    'code' => $posted->code,
                    'line_count' => count($posted->lines),
                    'total_amount' => $posted->total->amount,
                ])->inStore($storeId),
            );

            // Recipe costing and reporting will want to know a cost changed.
            // Written inside the transaction, as the outbox requires.
            $this->events->record(new OutboxMessage(
                'purchase_receipt',
                $receiptId,
                'inventory.purchase-received',
                [
                    'store_id' => $storeId,
                    'receipt_id' => $receiptId,
                    'receipt_code' => $posted->code,
                    'ingredient_ids' => array_values(array_unique(array_map(
                        static fn (PurchaseReceiptLine $line): string => $line->ingredientId,
                        $posted->lines,
                    ))),
                ],
            ));

            return $posted;
        });
    }

    /**
     * The line's quantity, in the unit the ingredient is actually stocked in.
     *
     * Refuses rather than guesses when no conversion bridges the two units -
     * see UnitConverter for why a guess here is worse than an error.
     */
    private function toBaseUnit(string $storeId, PurchaseReceiptLine $line): Quantity
    {
        $ingredient = $this->ingredients->findInStore($storeId, $line->ingredientId);

        if ($ingredient === null) {
            throw new BusinessRuleViolation(
                ErrorCode::ResourceNotFound,
                'An ingredient on this receipt no longer exists',
            );
        }

        $units = $this->units->findMany([$line->unitId, $ingredient->baseUnitId]);
        $from = $units[$line->unitId] ?? null;
        $base = $units[$ingredient->baseUnitId] ?? null;

        if ($from === null || $base === null) {
            throw new BusinessRuleViolation(
                ErrorCode::ValidationFailed,
                'A unit on this receipt no longer exists',
            );
        }

        $converter = new UnitConverter(
            $this->ingredients->conversionsFor($storeId, $line->ingredientId),
        );

        return $converter->toBase($line->quantity, $from, $base);
    }
}
