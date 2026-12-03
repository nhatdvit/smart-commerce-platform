<?php

declare(strict_types=1);

namespace App\Modules\Order\Application\DTO;

use App\Shared\Domain\ValueObject\Money;

/**
 * One dish's share of a window: how many sold, what they brought in, and what
 * the ones with a recorded cost cost.
 *
 * Grouped by variant and by the NAMES the lines were sold under, because those
 * names are snapshots: a dish renamed half way through the window honestly
 * appears as two rows, which is what the receipts say happened.
 */
final readonly class SoldProductTotals
{
    public function __construct(
        /** Null when the variant has since been deleted from the catalogue. */
        public ?string $variantId,
        public string $productName,
        public string $variantName,
        public int $quantity,
        /** Sum of the lines' totals - not the orders', so fees are excluded. */
        public Money $revenue,
        /** Cost of the units that carry a cost snapshot. */
        public Money $costedCogs,
        /** Units sold with no cost snapshot at all: unknown, not free. */
        public int $uncostedQuantity,
    ) {}
}
