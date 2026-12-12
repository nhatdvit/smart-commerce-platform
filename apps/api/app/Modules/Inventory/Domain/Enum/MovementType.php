<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Domain\Enum;

/**
 * Why stock moved.
 *
 * Every change to a shelf is one of these, and the ledger stores nothing
 * else: there is no path that adjusts a balance without saying why
 * (CLAUDE.md section 6 - the database is the source of truth, and a balance
 * nobody can explain is not truth).
 *
 * The sign is part of the meaning, not a separate flag, and the database
 * enforces the pairing: an `_IN` always carries a positive quantity and an
 * `_OUT` always a negative one, so summing the column gives the balance.
 */
enum MovementType: string
{
    case PurchaseIn = 'PURCHASE_IN';
    case ProductionIn = 'PRODUCTION_IN';
    case AdjustmentIn = 'ADJUSTMENT_IN';
    case ReturnIn = 'RETURN_IN';

    case SaleOut = 'SALE_OUT';
    case WasteOut = 'WASTE_OUT';
    case ProductionOut = 'PRODUCTION_OUT';
    case AdjustmentOut = 'ADJUSTMENT_OUT';
    case ReturnOut = 'RETURN_OUT';

    /** True when this type adds to the shelf. */
    public function isInbound(): bool
    {
        return str_ends_with($this->value, '_IN');
    }
}
