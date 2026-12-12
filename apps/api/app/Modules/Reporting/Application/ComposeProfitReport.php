<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Application;

use App\Modules\Catalog\Application\Contract\ProvidesVariantCosts;
use App\Modules\Finance\Application\Contract\ProvidesExpenseTotals;
use App\Modules\Order\Application\Contract\ProvidesSalesTotals;
use App\Modules\Order\Application\DTO\SoldProductTotals;
use App\Modules\Reporting\Application\DTO\CostCoverage;
use App\Modules\Reporting\Application\DTO\ProductProfitLine;
use App\Modules\Reporting\Application\DTO\ProfitReport;
use App\Shared\Domain\ValueObject\Money;
use Carbon\CarbonImmutable;

/**
 * Builds one window's profit and loss out of three exported read models.
 *
 * This module owns no tables. It asks Order what was sold and what those sales
 * cost, Finance what the shop spent, and Catalog what dishes cost today - each
 * through its module's own application contract, never its schema (CLAUDE.md
 * section 3). Adding a fourth source later, say a recipe-derived cost from
 * Inventory Phase 2, changes this file and nothing else.
 *
 * It is also an HTTP-free use case on purpose, so the same validated figures
 * can later be served to a scheduled report or an AI tool without a controller
 * in the way (CLAUDE.md sections 3 and 11).
 */
final readonly class ComposeProfitReport
{
    /**
     * Dishes returned in the breakdown. Generous on purpose: the list is
     * ranked by profit, so a tight cap would cut off the loss-makers first.
     */
    private const int PRODUCT_LIMIT = 100;

    /** Dishes named in the "no cost recorded yet" warning. */
    private const int UNCOSTED_NAME_LIMIT = 8;

    public function __construct(
        private ProvidesSalesTotals $sales,
        private ProvidesExpenseTotals $expenses,
        private ProvidesVariantCosts $variantCosts,
    ) {}

    /**
     * @param  CarbonImmutable  $from  inclusive instant
     * @param  CarbonImmutable  $to  exclusive instant
     * @param  string  $timeZone  the store's own, for turning the window into days
     */
    public function forRange(
        string $storeId,
        CarbonImmutable $from,
        CarbonImmutable $to,
        string $timeZone,
    ): ProfitReport {
        $sales = $this->sales->forRange($storeId, $from, $to);

        /*
         * The window as the store's own calendar sees it.
         *
         * Orders are filtered on an instant; expenses are recorded against a
         * civil date, because "tiền điện ngày 2/12" is a day and not a moment.
         * `to` is exclusive, so the last day of the window is the day one
         * second before it - without that subtraction a window ending at
         * midnight would charge a whole extra day of rent to it.
         */
        $firstDay = $from->setTimezone($timeZone)->startOfDay();
        $lastDay = $to->setTimezone($timeZone)->subSecond()->startOfDay();

        if ($lastDay->lessThan($firstDay)) {
            $lastDay = $firstDay;
        }

        $expenses = $this->expenses->forRange($storeId, $firstDay, $lastDay);

        // Today's cost for the dishes whose sales have no snapshot, so the
        // estimate below has something honest to be built from. Only those:
        // a dish sold entirely with snapshots needs no lookup at all.
        $needsEstimate = [];

        foreach ($sales->products as $product) {
            if ($product->uncostedQuantity > 0 && $product->variantId !== null) {
                $needsEstimate[] = $product->variantId;
            }
        }

        $currentCosts = $this->variantCosts->forStore($storeId, array_values(array_unique($needsEstimate)));

        $estimatedCogs = $sales->costedCogs;
        $unestimableLines = 0;
        $uncostedNames = [];
        $lines = [];

        foreach ($sales->products as $product) {
            $estimate = $this->estimateFor($product, $currentCosts);

            $estimatedCogs = $estimatedCogs->plus($estimate ?? Money::zero());

            if ($product->uncostedQuantity > 0) {
                $uncostedNames[] = $this->label($product);

                if ($estimate === null) {
                    // No cost anywhere for this dish. Counted, never guessed.
                    $unestimableLines++;
                }
            }

            $lines[] = $this->toLine($product, $estimate);
        }

        return new ProfitReport(
            from: $from,
            to: $to,
            firstDay: $firstDay->format('Y-m-d'),
            lastDay: $lastDay->format('Y-m-d'),
            revenue: $sales->revenue,
            orderCount: $sales->orderCount,
            cogs: $sales->costedCogs,
            estimatedCogs: $estimatedCogs,
            expenses: $expenses,
            coverage: new CostCoverage(
                costedLineCount: $sales->costedLineCount,
                uncostedLineCount: $sales->uncostedLineCount,
                uncostedProductNames: array_slice(array_values(array_unique($uncostedNames)), 0, self::UNCOSTED_NAME_LIMIT),
                unestimableLineCount: $unestimableLines,
            ),
            products: $this->rank($lines),
        );
    }

    /**
     * What the uncosted units of this dish would have cost at today's price.
     *
     * Null when nobody has recorded a cost for it at all - which is the whole
     * point: an absent cost stays absent rather than becoming a zero that
     * reads as pure profit.
     *
     * @param  array<string, Money>  $currentCosts
     */
    private function estimateFor(SoldProductTotals $product, array $currentCosts): ?Money
    {
        if ($product->uncostedQuantity === 0) {
            return Money::zero();
        }

        $current = $product->variantId === null ? null : ($currentCosts[$product->variantId] ?? null);

        return $current?->times($product->uncostedQuantity);
    }

    private function toLine(SoldProductTotals $product, ?Money $estimate): ProductProfitLine
    {
        $complete = $product->uncostedQuantity === 0;
        // Nothing known at all: no snapshot on any unit and no current price.
        $nothingKnown = ! $complete && $estimate === null && $product->costedCogs->isZero();

        return new ProductProfitLine(
            variantId: $product->variantId,
            productName: $product->productName,
            variantName: $product->variantName,
            quantity: $product->quantity,
            revenue: $product->revenue,
            cogs: $nothingKnown ? null : $product->costedCogs->plus($estimate ?? Money::zero()),
            costIsComplete: $complete,
            costIsEstimated: ! $complete && $estimate !== null,
            unknownQuantity: $estimate === null ? $product->uncostedQuantity : 0,
        );
    }

    /** "Bánh mì thịt (Lớn)", or just the dish when there is one size. */
    private function label(SoldProductTotals $product): string
    {
        return $product->variantName === '' || $product->variantName === 'Mặc định'
            ? $product->productName
            : sprintf('%s (%s)', $product->productName, $product->variantName);
    }

    /**
     * Biggest contributor first, and the unknowns last.
     *
     * Ranked by profit rather than by revenue, because that is the question
     * this report exists to answer. A dish whose cost is unknown has no profit
     * to rank, so it sorts to the end instead of being treated as zero.
     *
     * @param  list<ProductProfitLine>  $lines
     * @return list<ProductProfitLine>
     */
    private function rank(array $lines): array
    {
        usort($lines, static function (ProductProfitLine $a, ProductProfitLine $b): int {
            $left = $a->profit();
            $right = $b->profit();

            if ($left === null && $right === null) {
                return $b->revenue->amount <=> $a->revenue->amount;
            }

            if ($left === null) {
                return 1;
            }

            if ($right === null) {
                return -1;
            }

            return $right->amount <=> $left->amount;
        });

        return array_slice($lines, 0, self::PRODUCT_LIMIT);
    }
}
