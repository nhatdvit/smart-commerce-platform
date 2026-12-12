<?php

declare(strict_types=1);

namespace App\Modules\Finance\Domain\Enum;

/**
 * Whether a spending category is still offered when recording an expense.
 *
 * Archived rather than deleted, for the same reason an ingredient is: last
 * quarter's expenses were filed under it, and a report of last quarter has to
 * stay readable (CLAUDE.md section 7).
 */
enum ExpenseCategoryStatus: string
{
    case Active = 'ACTIVE';
    case Archived = 'ARCHIVED';

    /** Whether a new expense may still be filed under this category. */
    public function isSelectable(): bool
    {
        return $this === self::Active;
    }
}
