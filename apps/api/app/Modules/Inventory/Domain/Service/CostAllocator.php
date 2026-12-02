<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Domain\Service;

use App\Shared\Domain\ValueObject\Money;

/**
 * Spreads a shared amount - freight, a discount - across the lines it belongs to.
 *
 * Why this is its own class rather than three lines inside the posting
 * action: allocation is where money quietly disappears. Dividing 10.000d of
 * freight across three lines in proportion gives three amounts that, rounded
 * independently, sum to 9.999d. Do that on every receipt and the value of the
 * shelf drifts below what the shop actually paid, with nothing in the ledger
 * to explain the gap.
 *
 * So the remainder is not dropped: it goes to the lines that came closest to
 * earning another dong. The two guarantees this class makes, both asserted by
 * its tests, are that the allocations sum to exactly the amount handed in,
 * and that no line is allocated more than its own weight - which is what lets
 * the same method subtract a discount as safely as it adds freight.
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

        /** @var array<int, numeric-string> $fractions how close each line came to another dong */
        $fractions = [];

        foreach ($weights as $index => $weight) {
            // bcmath rather than `$total * $weight`, which silently becomes a
            // float once the product passes 2^63 and starts rounding. Both
            // factors are allowed up to ten billion dong, so that product is
            // reachable on a large enough receipt.
            $product = bcmul((string) $total->amount, (string) $weight);

            // Floor: every line gets its whole share and never more, so the
            // remainder below is always non-negative.
            $allocated[$index] = (int) bcdiv($product, (string) $sum, 0);

            /** @var numeric-string $fraction bcmod of two numeric strings is one */
            $fraction = bcmod($product, (string) $sum);
            $fractions[$index] = $fraction;
        }

        $remainder = $total->amount - array_sum($allocated);

        foreach (self::byLargestFraction($fractions) as $index) {
            if ($remainder <= 0) {
                break;
            }

            $allocated[$index]++;
            $remainder--;
        }

        return array_values($allocated);
    }

    /**
     * The order in which lines receive the leftover dong.
     *
     * Largest fractional part first - the line that came closest to earning
     * another dong gets it. The obvious alternative, handing the whole
     * remainder to the biggest line, is safe when the shared cost is ADDED
     * but not when it is subtracted: a discount spread over many tiny lines
     * can floor to nothing everywhere, and dumping the remainder on one line
     * would take more off it than the line is worth, leaving a negative cost
     * on the shelf. This way no line is ever allocated more than its own
     * weight, so a discount within the subtotal can never do that.
     *
     * Ties go to the earlier line, so the result is stable rather than
     * dependent on sort order.
     *
     * @param  array<int, numeric-string>  $fractions
     * @return list<int>
     */
    private static function byLargestFraction(array $fractions): array
    {
        $order = array_keys($fractions);

        usort($order, static function (int $a, int $b) use ($fractions): int {
            $compare = bccomp($fractions[$b], $fractions[$a]);

            return $compare !== 0 ? $compare : $a <=> $b;
        });

        return $order;
    }

    /** @return list<int> */
    private static function spreadEvenly(int $amount, int $count): array
    {
        $each = intdiv($amount, $count);
        $allocated = array_fill(0, $count, $each);
        $allocated[0] += $amount - ($each * $count);

        return $allocated;
    }
}
