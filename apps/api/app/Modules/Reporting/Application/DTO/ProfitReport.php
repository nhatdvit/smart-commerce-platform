<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Application\DTO;

use App\Modules\Finance\Application\DTO\ExpenseTotals;
use App\Shared\Domain\ValueObject\Money;
use Carbon\CarbonImmutable;

/**
 * Lãi hay lỗ: one window's profit and loss, and how much of it is known.
 *
 * The three lines of the statement, in the order an owner reads them:
 *
 *     Doanh thu            revenue
 *   - Giá vốn hàng bán     cogs          (what the dishes sold cost)
 *   = Lãi gộp              grossProfit()
 *   - Chi phí vận hành     expenses      (rent, wages, electricity)
 *   = Lợi nhuận            netProfit()   - negative is a real answer
 *
 * ## Two COGS figures, and why
 *
 * `cogs` counts only order lines that carry a cost snapshot taken when they
 * were sold. It is the honest figure and the one the screen headlines.
 *
 * `estimatedCogs` additionally values lines with no snapshot at TODAY's cost
 * price for the same dish. It exists for one situation, which is also the
 * commonest: a shop that has just entered its costs has a month of sales
 * behind it with no snapshots at all, and a report that answered "lãi gộp:
 * không biết" until the next month would be useless to them. It is labelled an
 * estimate everywhere it appears and it is never the headline when the exact
 * figure is available.
 *
 * Neither figure ever invents a cost for a dish whose cost nobody has recorded
 * anywhere: those units stay in `coverage->unestimableLineCount`, and the
 * screen says how many there are (CLAUDE.md section 11 on never inventing
 * price or stock data, applied to the same principle for cost).
 */
final readonly class ProfitReport
{
    public function __construct(
        /** The order window, as instants: half-open `[from, to)`. */
        public CarbonImmutable $from,
        public CarbonImmutable $to,
        /** The same window as civil dates in the store's calendar, inclusive. */
        public string $firstDay,
        public string $lastDay,
        public Money $revenue,
        public int $orderCount,
        public Money $cogs,
        public Money $estimatedCogs,
        public ExpenseTotals $expenses,
        public CostCoverage $coverage,
        /** @var list<ProductProfitLine> biggest contributor first */
        public array $products,
    ) {}

    /** Revenue less the cost of the goods sold, from snapshots alone. */
    public function grossProfit(): Money
    {
        return $this->revenue->minus($this->cogs);
    }

    /** The same, with uncosted lines valued at today's prices. */
    public function estimatedGrossProfit(): Money
    {
        return $this->revenue->minus($this->estimatedCogs);
    }

    /** What is left after operating costs. Negative means the window lost money. */
    public function netProfit(): Money
    {
        return $this->grossProfit()->minus($this->expenses->total);
    }

    public function estimatedNetProfit(): Money
    {
        return $this->estimatedGrossProfit()->minus($this->expenses->total);
    }

    /**
     * Gross profit as a share of revenue, or null when nothing was sold.
     *
     * A ratio is not money, so a float is correct here - unlike the amounts
     * above, which stay whole dong throughout (CLAUDE.md section 6).
     */
    public function grossMarginRatio(): ?float
    {
        if ($this->revenue->isZero()) {
            return null;
        }

        return round($this->grossProfit()->amount / $this->revenue->amount, 4);
    }

    public function netMarginRatio(): ?float
    {
        if ($this->revenue->isZero()) {
            return null;
        }

        return round($this->netProfit()->amount / $this->revenue->amount, 4);
    }

    /**
     * Whether this window actually made money.
     *
     * Null, not false, when there is nothing to judge: a day with no sales and
     * no costs is not a loss-making day, it is a day with no answer.
     */
    public function isProfitable(): ?bool
    {
        if ($this->revenue->isZero() && $this->expenses->total->isZero()) {
            return null;
        }

        return ! $this->netProfit()->isNegative();
    }
}
