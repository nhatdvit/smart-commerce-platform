<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Domain\Enum;

/**
 * Whether a stocked thing or a supplier is still in use.
 *
 * There is no DELETED: an ingredient that has ever moved is part of what a
 * dish cost, and a supplier is part of what a receipt recorded. Retiring one
 * is a status change, never a row disappearing (CLAUDE.md section 7).
 */
enum InventoryStatus: string
{
    case Active = 'ACTIVE';
    case Archived = 'ARCHIVED';
}
