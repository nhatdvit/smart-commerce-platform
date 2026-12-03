<?php

declare(strict_types=1);

namespace App\Modules\Finance\Infrastructure\Persistence;

use App\Modules\Finance\Domain\Contract\ExpenseRepository;
use App\Modules\Finance\Domain\Entity\Expense;
use App\Modules\Finance\Domain\ValueObject\AllocationPeriod;
use App\Modules\Finance\Infrastructure\Persistence\Model\Expense as ExpenseModel;
use App\Modules\Identity\Application\StaffDirectory;
use App\Shared\Domain\ValueObject\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Recorded spending, on Eloquent. Store-scoped on every path.
 *
 * Staff names come from Identity's exported directory rather than a join into
 * its table, which is the dependency CLAUDE.md section 3 forbids - and one
 * query for a whole page either way.
 */
final readonly class EloquentExpenseRepository implements ExpenseRepository
{
    private const int MAX_LIMIT = 100;

    public function __construct(private StaffDirectory $staff) {}

    public function findInStore(string $storeId, string $expenseId): ?Expense
    {
        $row = ExpenseModel::query()
            ->with('category')
            ->where('store_id', $storeId)
            ->whereKey($expenseId)
            ->first();

        if ($row === null) {
            return null;
        }

        return $this->toEntity($row, $this->namesFor(new Collection([$row])));
    }

    /**
     * @param  list<string>  $categoryIds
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
    ): array {
        $limit = max(1, min($limit, self::MAX_LIMIT));

        $query = ExpenseModel::query()->with('category')->where('store_id', $storeId);

        // Filtered by the day the money left, not by the allocation period:
        // this is the bookkeeping list, where an operator is looking for the
        // row they entered, not a report of what a window cost.
        if ($from !== null) {
            $query->where('incurred_on', '>=', $from->format('Y-m-d'));
        }

        if ($to !== null) {
            $query->where('incurred_on', '<=', $to->format('Y-m-d'));
        }

        if ($categoryIds !== []) {
            $query->whereIn('category_id', $categoryIds);
        }

        if ($search !== null && trim($search) !== '') {
            $needle = '%'.trim($search).'%';
            $query->where(function (Builder $scoped) use ($needle): void {
                $scoped->where('description', 'ilike', $needle)
                    ->orWhere('note', 'ilike', $needle);
            });
        }

        // Cursor over the UUIDv7 key, the convention the other list endpoints
        // use: time-ordered, so "id descending" is "newest first" and a page
        // cannot shift under a client that is adding rows.
        if ($cursor !== null && $cursor !== '') {
            $query->where('id', '<', $cursor);
        }

        $rows = $query->orderByDesc('id')->limit($limit + 1)->get();

        $hasMore = $rows->count() > $limit;
        $page = $hasMore ? $rows->take($limit) : $rows;
        $names = $this->namesFor($page);
        $last = $page->last();

        return [
            'items' => array_values(
                $page->map(fn (ExpenseModel $row): Expense => $this->toEntity($row, $names))->all(),
            ),
            'next_cursor' => $hasMore && $last instanceof ExpenseModel ? $last->id : null,
            'has_more' => $hasMore,
        ];
    }

    /** @return list<Expense> */
    public function overlapping(string $storeId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $first = $from->format('Y-m-d');
        $last = $to->format('Y-m-d');

        $rows = ExpenseModel::query()
            ->with('category')
            ->where('store_id', $storeId)
            ->where(function (Builder $scoped) use ($first, $last): void {
                // A spread expense counts when its period overlaps the window
                // at all; the share of it that belongs here is arithmetic the
                // domain does, not SQL (see AllocationPeriod).
                $scoped
                    ->where(function (Builder $spread) use ($first, $last): void {
                        $spread->whereNotNull('period_start')
                            ->where('period_start', '<=', $last)
                            ->where('period_end', '>=', $first);
                    })
                    // A one-off expense counts when the day it was paid falls
                    // inside the window.
                    ->orWhere(function (Builder $oneOff) use ($first, $last): void {
                        $oneOff->whereNull('period_start')
                            ->whereBetween('incurred_on', [$first, $last]);
                    });
            })
            ->orderBy('incurred_on')
            ->get();

        $names = $this->namesFor($rows);

        return array_values($rows->map(fn (ExpenseModel $row): Expense => $this->toEntity($row, $names))->all());
    }

    public function create(Expense $expense): Expense
    {
        $row = ExpenseModel::query()->create($this->toAttributes($expense));

        return $this->toEntity($row->refresh()->load('category'), $this->namesFor(new Collection([$row])));
    }

    public function update(string $expenseId, Expense $expense): Expense
    {
        $row = ExpenseModel::query()
            ->where('store_id', $expense->storeId)
            ->whereKey($expenseId)
            ->firstOrFail();

        // recorded_by is who ENTERED the row first and is not rewritten by an
        // edit: the audit trail already carries who changed it, and replacing
        // it would erase the only record of who booked the expense.
        $attributes = $this->toAttributes($expense);
        unset($attributes['recorded_by']);

        $row->update($attributes);

        $fresh = $row->refresh()->load('category');

        return $this->toEntity($fresh, $this->namesFor(new Collection([$fresh])));
    }

    public function delete(string $storeId, string $expenseId): bool
    {
        return ExpenseModel::query()
            ->where('store_id', $storeId)
            ->whereKey($expenseId)
            ->delete() > 0;
    }

    /**
     * @param  Collection<int, ExpenseModel>  $rows
     * @return array<string, string>
     */
    private function namesFor(Collection $rows): array
    {
        /** @var list<string> $ids */
        $ids = array_values(array_filter(
            $rows->pluck('recorded_by')->all(),
            static fn (mixed $id): bool => is_string($id) && $id !== '',
        ));

        return $ids === [] ? [] : $this->staff->namesByIds($ids);
    }

    /** @return array<string, mixed> */
    private function toAttributes(Expense $expense): array
    {
        return [
            'store_id' => $expense->storeId,
            'category_id' => $expense->categoryId,
            'description' => $expense->description,
            'total_amount' => $expense->amount->amount,
            'currency' => $expense->amount->currency,
            'incurred_on' => $expense->incurredOnDate(),
            'period_start' => $expense->period?->startDate(),
            'period_end' => $expense->period?->endDate(),
            'note' => $expense->note,
            'recorded_by' => $expense->recordedBy,
        ];
    }

    /** @param array<string, string> $names */
    private function toEntity(ExpenseModel $row, array $names): Expense
    {
        $period = $row->period_start !== null && $row->period_end !== null
            ? AllocationPeriod::between($row->period_start, $row->period_end)
            : null;

        return Expense::create(
            id: $row->id,
            storeId: $row->store_id,
            categoryId: $row->category_id,
            description: $row->description,
            amount: Money::vnd($row->total_amount),
            incurredOn: $row->incurred_on,
            period: $period,
            note: $row->note,
            recordedBy: $row->recorded_by,
            categoryName: $row->category?->name,
            recordedByName: $row->recorded_by === null ? null : ($names[$row->recorded_by] ?? null),
        );
    }
}
