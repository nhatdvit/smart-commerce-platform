<?php

declare(strict_types=1);

namespace App\Modules\Order\Domain\Entity;

use App\Modules\Order\Domain\ValueObject\OrderItemModifier;
use App\Shared\Domain\Exception\BusinessRuleViolation;
use App\Shared\Domain\ValueObject\DisplayName;
use App\Shared\Domain\ValueObject\Money;
use App\Shared\Presentation\Http\ErrorCode;

/**
 * One line of an order: an immutable snapshot of what was agreed.
 *
 * Names and prices are COPIES, not references (CLAUDE.md section 6). The
 * product and variant ids are kept for reporting and are nullable, because the
 * line has to stay readable even if the master data is archived or gone -
 * renaming a dish must never rewrite yesterday's receipts. Its modifiers are
 * snapshots on the same terms; see {@see OrderItemModifier}.
 *
 * `modifiersTotal` and `lineTotal` are both DERIVED here rather than accepted,
 * so neither can disagree with the parts it summarises. The line-total formula
 * is also a CHECK constraint on `order_items`.
 */
final readonly class OrderItem
{
    /** @param list<OrderItemModifier> $modifiers */
    private function __construct(
        public ?string $id,
        public ?string $productId,
        public ?string $variantId,
        public string $productName,
        public string $variantName,
        public int $quantity,
        public Money $unitPrice,
        /** Per unit, summed across the line's modifiers. */
        public Money $modifiersTotal,
        public Money $lineTotal,
        public ?string $note,
        public int $sortOrder,
        /**
         * What one unit of the DISH cost the shop, snapshotted at checkout
         * beside the price. The toppings' own costs sit on their own
         * snapshots; {@see self::lineCost()} adds them up. Null when no cost
         * was recorded for the variant at the time - an honest "unknown",
         * never a zero, because a zero would report this line as pure profit
         * (CLAUDE.md section 6).
         */
        public ?Money $unitCost = null,
        /** @var list<OrderItemModifier> */
        public array $modifiers = [],
    ) {}

    /**
     * @param  list<OrderItemModifier>  $modifiers
     */
    public static function create(
        ?string $id,
        ?string $productId,
        ?string $variantId,
        string $productName,
        string $variantName,
        int $quantity,
        Money $unitPrice,
        array $modifiers = [],
        ?string $note = null,
        int $sortOrder = 0,
        ?Money $unitCost = null,
    ): self {
        $productName = DisplayName::normalise($productName);
        $variantName = DisplayName::normalise($variantName);
        $modifiers = array_values($modifiers);
        $modifiersTotal = self::sumOf($modifiers);

        if ($productName === '') {
            // Without the name the line is unreadable, which defeats the whole
            // point of snapshotting it.
            throw new BusinessRuleViolation(
                ErrorCode::ValidationFailed,
                'An order line needs the product name it was sold under',
                [['field' => 'product_name', 'message' => 'Thiếu tên món trong dòng đơn hàng.']],
            );
        }

        if ($quantity < 1) {
            throw new BusinessRuleViolation(
                ErrorCode::ValidationFailed,
                'An order line needs a quantity of at least one',
                [['field' => 'quantity', 'message' => 'Số lượng phải từ 1 trở lên.']],
            );
        }

        if ($unitPrice->isNegative()) {
            throw new BusinessRuleViolation(
                ErrorCode::ValidationFailed,
                'An order line cannot carry a negative price',
                [['field' => 'unit_price', 'message' => 'Giá phải là số nguyên đồng, không âm.']],
            );
        }

        if ($unitCost !== null && $unitCost->isNegative()) {
            throw new BusinessRuleViolation(
                ErrorCode::ValidationFailed,
                'An order line cannot carry a negative cost',
                [['field' => 'unit_cost', 'message' => 'Giá vốn phải là số nguyên đồng, không âm.']],
            );
        }

        $note = $note === null ? null : trim($note);

        return new self(
            $id,
            $productId,
            $variantId,
            $productName,
            // A dish sold without a size still needs a readable variant name.
            $variantName === '' ? 'Mặc định' : $variantName,
            $quantity,
            $unitPrice,
            $modifiersTotal,
            $unitPrice->plus($modifiersTotal)->times($quantity),
            $note === '' ? null : $note,
            $sortOrder,
            $unitCost,
            $modifiers,
        );
    }

    /**
     * A line as stored, with its recorded total trusted.
     *
     * The repository maps rows through this. Recomputing on read would quietly
     * rewrite a historical receipt whose prices were agreed under different
     * rules, so the stored number wins - which is also why `$modifiersTotal`
     * is taken here and derived in {@see self::create()}.
     *
     * @param  list<OrderItemModifier>  $modifiers
     */
    public static function stored(
        string $id,
        ?string $productId,
        ?string $variantId,
        string $productName,
        string $variantName,
        int $quantity,
        Money $unitPrice,
        Money $modifiersTotal,
        Money $lineTotal,
        ?string $note,
        int $sortOrder,
        ?Money $unitCost = null,
        array $modifiers = [],
    ): self {
        return new self(
            $id,
            $productId,
            $variantId,
            $productName,
            $variantName,
            $quantity,
            $unitPrice,
            $modifiersTotal,
            $lineTotal,
            $note,
            $sortOrder,
            $unitCost,
            array_values($modifiers),
        );
    }

    /**
     * What this whole line cost the shop, or null when any part is unknown.
     *
     * The dish AND its toppings: a line that earns the price of an extra egg
     * has to be charged the cost of one too. One unrecorded cost anywhere in
     * the line makes the whole figure unknown rather than merely incomplete,
     * because a partial cost reported as a total overstates the margin -
     * which is the error the nullable cost columns exist to prevent
     * (CLAUDE.md section 6).
     */
    public function lineCost(): ?Money
    {
        if ($this->unitCost === null) {
            return null;
        }

        $unit = $this->unitCost;

        foreach ($this->modifiers as $modifier) {
            if ($modifier->unitCost === null) {
                return null;
            }

            $unit = $unit->plus($modifier->unitCost);
        }

        return $unit->times($this->quantity);
    }

    /** What this line earned, or null when the cost is unknown. */
    public function lineProfit(): ?Money
    {
        $cost = $this->lineCost();

        return $cost === null ? null : $this->lineTotal->minus($cost);
    }

    /**
     * The per-unit price of every modifier on this line, added up.
     *
     * @param  list<OrderItemModifier>  $modifiers
     */
    private static function sumOf(array $modifiers): Money
    {
        $total = Money::zero();

        foreach ($modifiers as $modifier) {
            $total = $total->plus($modifier->unitPrice);
        }

        return $total;
    }
}
