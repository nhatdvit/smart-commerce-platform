<?php

declare(strict_types=1);

namespace App\Modules\Finance\Presentation\Http\Resource;

use App\Modules\Finance\Domain\Entity\Expense;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One recorded expense, as the API serves it.
 *
 * Wraps the DOMAIN expense, not an Eloquent row, so the response shape is
 * decided here and cannot drift with a column rename (CLAUDE.md section 16).
 *
 * @property-read Expense $resource
 */
final class ExpenseResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $expense = $this->resource;
        $period = $expense->period;

        return [
            'id' => $expense->id,
            'category_id' => $expense->categoryId,
            'category_name' => $expense->categoryName,
            'description' => $expense->description,
            // Money is always an object with its currency, amount as a string:
            // a JSON number cannot hold 64-bit dong safely in every client.
            'total_amount' => $expense->amount->jsonSerialize(),
            'incurred_on' => $expense->incurredOnDate(),
            'period_start' => $period?->startDate(),
            'period_end' => $period?->endDate(),
            // Spelled out so a client never has to work out from two dates
            // whether this figure is being spread across days.
            'is_allocated' => $period !== null && ! $period->isSingleDay(),
            'allocation_days' => $period === null ? 1 : $period->dayCount(),
            'note' => $expense->note,
            'recorded_by_name' => $expense->recordedByName,
        ];
    }
}
