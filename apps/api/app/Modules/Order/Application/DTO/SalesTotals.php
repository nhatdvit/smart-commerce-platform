<?php

declare(strict_types=1);

namespace App\Modules\Order\Application\DTO;

use App\Shared\Domain\ValueObject\Money;

/**
 * What a store sold over one window, and what the sold dishes cost it.
 *
 * Two figures that look similar and are not:
 *
 *   - `revenue` is the sum of ORDER totals, so it includes delivery fees, tax
 *     and discounts (all zero today, by CLAUDE.md section 15) exactly as the
 *     dashboard's revenue card does.
 *   - the per-product `revenue` figures are sums of LINE totals, which do not
 *     include those order-level amounts. They will stop adding up to the total
 *     above the day fees become non-zero, and that is correct, not a bug.
 *
 * `costedCogs` counts only lines that carry a cost snapshot. The two line
 * counts beside it are what lets a report say how much of its own answer is
 * actually known rather than presenting a figure built on a third of the data
 * as if it were the whole truth.
 */
final readonly class SalesTotals
{
    public function __construct(
        public Money $revenue,
        public int $orderCount,
        /** Cost of goods sold, from the snapshots that exist. */
        public Money $costedCogs,
        public int $costedLineCount,
        public int $uncostedLineCount,
        /** @var list<SoldProductTotals> highest revenue first */
        public array $products,
    ) {}

    /** Total order lines in the window, costed or not. */
    public function lineCount(): int
    {
        return $this->costedLineCount + $this->uncostedLineCount;
    }
}
