<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Domain\Service;

use App\Shared\Domain\ValueObject\Money;

/**
 * Spreads a shared cost - freight, handling - across the lines that caused it.
 *
 * Why this is its own class rather than three lines inside the posting
 * action: allocation is where money quietly disappears. Dividing 10.000d of
 * freight across three lines in proportion gives three amounts that, rounded
 * independently, sum to 9.999d. Do that on every receipt and the value of the
 * shelf drifts below what the shop actually paid, with nothing in the ledger
 * to explain the gap.
 *
 * So the remainder is not dropped: it is given to the largest line, which is
 * the line least distorted by receiving it. The guarantee this class makes,
 * and that its test asserts, is that the allocations always sum to exactly
 * the amount handed in.
 *
 * Framework-free (CLAUDE.md section 3).
 */
final readonly class CostAllocator
{
    /**
     * Share `$total` across `$weights`, in proportion, losing nothing.
     *
     * @param  list<int>  $weights  usually each line's own total, in dong
     * @return list<int> one allocation per weight, in the same order
     */
    public static function allocate(Money $total, array $weights): array
    {
        $count = count($weights);

        if ($count === 0) {
            return [];
        }

        $sum = array_sum($weights);

        // Nothing to spread, or nothing to spread it over. An equal split is
        // the only defensible answer when every line weighs zero - a free
        // sample consignment that still cost money to deliver.
        if ($total->amount === 0) {
            return array_fill(0, $count, 0);
        }

        if ($sum <= 0) {
            return self::spreadEvenly($total->amount, $count);
        }

        $allocated = [];

        foreach ($weights as $weight) {
            // intdiv-style floor on a non-negative product: every line gets
            // its whole share and never more, so the remainder is always
            // non-negative and can be given away below.
            $allocated[] = (int) floor($total->amount * $weight / $sum);
        }

        $remainder = $total->amount - array_sum($allocated);

        if ($remainder !== 0) {
            $allocated[self::largestIndex($weights)] += $remainder;
        }

        return array_values($allocated);
    }

    /** @return list<int> */
    private static function spreadEvenly(int $amount, int $count): array
    {
        $each = intdiv($amount, $count);
        $allocated = array_fill(0, $count, $each);
        $allocated[0] += $amount - ($each * $count);

        return $allocated;
    }

    /** @param  list<int>  $weights */
    private static function largestIndex(array $weights): int
    {
        $index = 0;

        foreach ($weights as $position => $weight) {
            if ($weight > $weights[$index]) {
                $index = $position;
            }
        }

        return $index;
    }
}
