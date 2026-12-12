<?php

declare(strict_types=1);

namespace App\Modules\Finance\Domain\Contract;

use App\Modules\Finance\Domain\Entity\ExpenseCategory;

/**
 * Persistence seam for the spending headings a store files costs under.
 *
 * Nothing deletes: expenses already filed under a category have to stay
 * readable, so retiring one is a status (CLAUDE.md §7).
 */
interface ExpenseCategoryRepository
{
    /**
     * This store's categories, in display order.
     *
     * @param  bool  $activeOnly  true for the picker, false for a report that
     *                            has to label an archived category too
     * @return list<ExpenseCategory>
     */
    public function forStore(string $storeId, bool $activeOnly = false): array;

    public function findInStore(string $storeId, string $categoryId): ?ExpenseCategory;

    public function nameExists(string $storeId, string $nameKey, ?string $exceptId = null): bool;

    public function create(ExpenseCategory $category): ExpenseCategory;

    public function update(string $categoryId, ExpenseCategory $category): ExpenseCategory;
}
