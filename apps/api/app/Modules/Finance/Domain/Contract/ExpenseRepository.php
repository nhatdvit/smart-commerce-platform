<?php

declare(strict_types=1);

namespace App\Modules\Finance\Domain\Contract;

use App\Modules\Finance\Domain\Entity\Expense;
use Carbon\CarbonImmutable;

/**
 * Persistence seam for recorded spending.
 *
 * Store-scoped on every path, so a cross-store read is impossible by
 * construction rather than by remembering a where clause (CLAUDE.md §8).
 */
interface ExpenseRepository
{
    /** Null when it does not exist, or belongs to another store. */
    public function findInStore(string $storeId, string $expenseId): ?Expense;

    /**
     * A page of this store's expenses, newest first.
     *
     * @param  list<string>  $categoryIds  empty means every category
     * @return array{items: list<Expense>, next_cursor: string|null, has_more: bool}
     */
    public function paginate(
        string $storeId,
        ?CarbonImmutable $from,
        ?CarbonImmutable $to,
        array $categoryIds,
        ?string $search,
        ?string $cursor,
        int $limit,
    ): array;

    /**
     * Every expense whose allocation touches the civil window `from`..`to`.
     *
     * Not paginated on purpose: the caller has to see all of them to add up
     * their shares, and a shop records tens of these a month, not thousands.
     * The window is inclusive at both ends - a window of days, not instants.
     *
     * @return list<Expense>
     */
    public function overlapping(string $storeId, CarbonImmutable $from, CarbonImmutable $to): array;

    public function create(Expense $expense): Expense;

    public function update(string $expenseId, Expense $expense): Expense;

    /** True when a row was removed; false when it was already gone. */
    public function delete(string $storeId, string $expenseId): bool;
}
