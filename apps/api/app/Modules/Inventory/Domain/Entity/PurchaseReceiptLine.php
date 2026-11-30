<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Domain\Entity;

use App\Modules\Inventory\Domain\ValueObject\Quantity;
use App\Shared\Domain\ValueObject\Money;

/**
 * One line of a goods receipt.
 *
 * `quantity` and `unitPrice` are as the invoice wrote them - two kilos at
 * 100.000d. `baseQuantity` and `landedCost` are what the shop actually took
 * on: the same amount in the ingredient's own unit, and the line's share of
 * freight added in. Both are null until the receipt is posted, because both
 * are resolved then and frozen, so a later edit to a unit conversion cannot
 * rewrite what a past receipt cost.
 */
final readonly class PurchaseReceiptLine
{
    /** @param numeric-string $unitPrice dong per purchase unit; a ratio, not money */
    public function __construct(
        public ?string $id,
        public string $ingredientId,
        public Quantity $quantity,
        public string $unitId,
        public string $unitPrice,
        public Money $lineTotal,
        public ?Quantity $baseQuantity = null,
        public ?Money $landedCost = null,
        public ?string $ingredientName = null,
    ) {}
}
