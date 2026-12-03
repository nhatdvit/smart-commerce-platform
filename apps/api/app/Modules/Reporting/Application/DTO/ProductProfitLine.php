<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Application\DTO;

use App\Shared\Domain\ValueObject\Money;

/**
 * One dish's contribution: what it sold for, what it cost, what is left.
 *
 * This is the line that answers the question a bestseller list cannot - "món
 * nào bán chạy mà lãi thấp?" (inventory-costing-phase0.md §5). A dish can be
 * top of the quantity chart and bottom of this one.
 */
final readonly class ProductProfitLine
{
    public function __construct(
        public ?string $variantId,
        public string $productName,
        public string $variantName,
        public int $quantity,
        public Money $revenue,
        /** Null when nothing is known about what these units cost. */
        public ?Money $cogs,
        /** True when every unit's cost came from its own sale-time snapshot. */
        public bool $costIsComplete,
        /** True when some units were valued at TODAY's cost, not the sale's. */
        public bool $costIsEstimated,
        /** Units with no cost from either source. */
        public int $unknownQuantity,
    ) {}

    /** Null when the cost is unknown: an unknown margin, not a perfect one. */
    public function profit(): ?Money
    {
        return $this->cogs === null ? null : $this->revenue->minus($this->cogs);
    }

    /** Profit as a share of revenue, or null when either side is unknown. */
    public function marginRatio(): ?float
    {
        $profit = $this->profit();

        if ($profit === null || $this->revenue->isZero()) {
            return null;
        }

        return round($profit->amount / $this->revenue->amount, 4);
    }
}
