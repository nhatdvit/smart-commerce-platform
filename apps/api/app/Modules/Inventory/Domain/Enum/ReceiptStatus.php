<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Domain\Enum;

/**
 * Where a goods receipt is in its life.
 *
 * Only POSTED moves stock or changes a cost. A DRAFT can be edited freely
 * because it has not touched anything; a POSTED receipt cannot be edited at
 * all, because its figures are what the shop actually paid and the ledger
 * entries derived from them already exist. Correcting a posted receipt means
 * a reversing entry, not an UPDATE.
 */
enum ReceiptStatus: string
{
    case Draft = 'DRAFT';
    case Posted = 'POSTED';
    case Cancelled = 'CANCELLED';

    /** Whether this receipt may still be changed or posted. */
    public function isEditable(): bool
    {
        return $this === self::Draft;
    }
}
