<?php

declare(strict_types=1);

namespace App\Modules\Finance\Infrastructure\Persistence;

use App\Modules\Finance\Application\Contract\ProvidesExpenseTotals;
use App\Modules\Finance\Application\DTO\ExpenseCategoryTotal;
use App\Modules\Finance\Application\DTO\ExpenseTotals;
use App\Modules\Finance\Domain\Contract\ExpenseRepository;
use App\Shared\Domain\ValueObject\Money;
use Carbon\CarbonImmutable;

/**
 * Serves Finance's exported read model to the Reporting module.
 *
 * Deliberately NOT a `SUM()` in SQL. An expense spread over a month
 * contributes only the days of it that fall inside the window, and that
 * apportioning is exact integer arithmetic the domain owns (see
 * `AllocationPeriod`). Adding the amounts in the database would either count a
 * month of rent against a single day or lose dong to floating point - both of
 * which CLAUDE.md section 6 rules out.
 *
 * The row count this walks is small by nature: a shop records tens of
 * expenses a month, and only those whose period touches the window are read.
 */
final readonly class EloquentExpenseTotalsProvider implements ProvidesExpenseTotals
{
    public function __construct(private ExpenseRepository $expenses) {}

    public function forRange(string $storeId, CarbonImmutable $from, CarbonImmutable $to): ExpenseTotals
    {
        $total = Money::zero();
        $uncategorised = Money::zero();
        $recordCount = 0;
        $allocatedRecordCount = 0;

        /** @var array<string, array{name: string, amount: Money}> $byCategory */
        $byCategory = [];

        foreach ($this->expenses->overlapping($storeId, $from, $to) as $expense) {
            $share = $expense->shareWithin($from, $to);

            // A record whose whole share rounds away contributes nothing and
            // is not counted: reporting "3 khoản chi" and a total of zero
            // would read as a bug.
            if ($share->isZero()) {
                continue;
            }

            $total = $total->plus($share);
            $recordCount++;

            if (! $share->equals($expense->amount)) {
                $allocatedRecordCount++;
            }

            if ($expense->categoryId === null) {
                $uncategorised = $uncategorised->plus($share);

                continue;
            }

            $existing = $byCategory[$expense->categoryId] ?? null;

            $byCategory[$expense->categoryId] = [
                'name' => $existing['name'] ?? ($expense->categoryName ?? 'Khác'),
                'amount' => ($existing['amount'] ?? Money::zero())->plus($share),
            ];
        }

        $lines = [];

        foreach ($byCategory as $categoryId => $entry) {
            $lines[] = new ExpenseCategoryTotal($categoryId, $entry['name'], $entry['amount']);
        }

        // Biggest first: the heading an owner needs to look at is the one
        // taking the most money, not the one added first.
        usort($lines, static fn (ExpenseCategoryTotal $a, ExpenseCategoryTotal $b): int => $b->amount->amount <=> $a->amount->amount);

        return new ExpenseTotals(
            total: $total,
            byCategory: $lines,
            uncategorised: $uncategorised,
            recordCount: $recordCount,
            allocatedRecordCount: $allocatedRecordCount,
        );
    }
}
