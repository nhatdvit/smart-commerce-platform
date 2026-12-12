<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application\DTO;

use App\Modules\Inventory\Domain\ValueObject\Quantity;
use App\Shared\Domain\ValueObject\Money;

/**
 * One line of a receipt, as the invoice wrote it.
 *
 * The line total is computed here rather than accepted: quantity times unit
 * price is arithmetic, not an opinion, and letting a client send a third
 * number invites the three to disagree.
 *
 * Rounded once, to whole dong, because a line total IS money - unlike the
 * unit price above it, which is a ratio and keeps its decimals.
 */
final readonly class PurchaseReceiptLineInput
{
    /** @param numeric-string $unitPrice dong per purchase unit */
    public function __construct(
        public string $ingredientId,
        public Quantity $quantity,
        public string $unitId,
        public string $unitPrice,
    ) {}

    public function lineTotal(): Money
    {
        $raw = bcmul($this->unitPrice, $this->quantity->value, 10);

        return Money::vnd((int) Quantity::round($raw, 0));
    }
}
