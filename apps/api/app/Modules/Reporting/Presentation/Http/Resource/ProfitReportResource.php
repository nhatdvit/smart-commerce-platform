<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Presentation\Http\Resource;

use App\Modules\Finance\Application\DTO\ExpenseCategoryTotal;
use App\Modules\Reporting\Application\DTO\ProductProfitLine;
use App\Modules\Reporting\Application\DTO\ProfitReport;
use App\Shared\Presentation\Http\IsoTimestamp;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The profit-and-loss response.
 *
 * Every amount is a Money object with a string amount, as everywhere else in
 * this API; every ratio is a plain number, because a ratio is not money. The
 * estimate is a separate object rather than a different value for the same
 * keys, so a client can never mistake one for the other: `cogs` is always the
 * figure built from real snapshots, and `estimate.cogs` is always the one that
 * includes today's prices for lines that have none.
 *
 * @property-read ProfitReport $resource
 */
final class ProfitReportResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $report = $this->resource;
        $coverage = $report->coverage;
        $expenses = $report->expenses;

        return [
            'range' => [
                'from' => IsoTimestamp::of($report->from),
                'to' => IsoTimestamp::of($report->to),
                // The same window in the store's own calendar, which is what
                // expenses were charged against.
                'first_day' => $report->firstDay,
                'last_day' => $report->lastDay,
            ],

            'revenue' => $report->revenue->jsonSerialize(),
            'order_count' => $report->orderCount,

            'cogs' => $report->cogs->jsonSerialize(),
            'gross_profit' => $report->grossProfit()->jsonSerialize(),
            'gross_margin_ratio' => $report->grossMarginRatio(),

            'expenses' => [
                'total' => $expenses->total->jsonSerialize(),
                'uncategorised' => $expenses->uncategorised->jsonSerialize(),
                'record_count' => $expenses->recordCount,
                // How many of those were spread over a longer period, so the
                // screen can explain why a figure is not a round bill amount.
                'allocated_record_count' => $expenses->allocatedRecordCount,
                'by_category' => array_map(
                    static fn (ExpenseCategoryTotal $line): array => [
                        'category_id' => $line->categoryId,
                        'name' => $line->categoryName,
                        'amount' => $line->amount->jsonSerialize(),
                    ],
                    $expenses->byCategory,
                ),
            ],

            'net_profit' => $report->netProfit()->jsonSerialize(),
            'net_margin_ratio' => $report->netMarginRatio(),
            // Null when there is nothing to judge: no sales and no costs is
            // not a loss-making window, it is a window with no answer.
            'is_profitable' => $report->isProfitable(),

            'estimate' => [
                'cogs' => $report->estimatedCogs->jsonSerialize(),
                'gross_profit' => $report->estimatedGrossProfit()->jsonSerialize(),
                'net_profit' => $report->estimatedNetProfit()->jsonSerialize(),
            ],

            'cost_coverage' => [
                'line_count' => $coverage->lineCount(),
                'costed_line_count' => $coverage->costedLineCount,
                'uncosted_line_count' => $coverage->uncostedLineCount,
                'unestimable_line_count' => $coverage->unestimableLineCount,
                'ratio' => $coverage->ratio(),
                'is_complete' => $coverage->isComplete(),
                'uncosted_product_names' => $coverage->uncostedProductNames,
            ],

            'products' => array_map(
                static fn (ProductProfitLine $line): array => [
                    'variant_id' => $line->variantId,
                    'product_name' => $line->productName,
                    'variant_name' => $line->variantName,
                    'quantity' => $line->quantity,
                    'revenue' => $line->revenue->jsonSerialize(),
                    'cogs' => $line->cogs?->jsonSerialize(),
                    'profit' => $line->profit()?->jsonSerialize(),
                    'margin_ratio' => $line->marginRatio(),
                    'cost_is_complete' => $line->costIsComplete,
                    'cost_is_estimated' => $line->costIsEstimated,
                    'unknown_quantity' => $line->unknownQuantity,
                ],
                $report->products,
            ),
        ];
    }
}
