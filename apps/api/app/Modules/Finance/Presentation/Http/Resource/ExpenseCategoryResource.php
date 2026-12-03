<?php

declare(strict_types=1);

namespace App\Modules\Finance\Presentation\Http\Resource;

use App\Modules\Finance\Domain\Entity\ExpenseCategory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One spending heading.
 *
 * @property-read ExpenseCategory $resource
 */
final class ExpenseCategoryResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $category = $this->resource;

        return [
            'id' => $category->id,
            'name' => $category->name,
            'sort_order' => $category->sortOrder,
            'status' => $category->status->value,
        ];
    }
}
