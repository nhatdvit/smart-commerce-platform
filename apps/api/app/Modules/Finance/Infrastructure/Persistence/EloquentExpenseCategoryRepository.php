<?php

declare(strict_types=1);

namespace App\Modules\Finance\Infrastructure\Persistence;

use App\Modules\Finance\Domain\Contract\ExpenseCategoryRepository;
use App\Modules\Finance\Domain\Entity\ExpenseCategory;
use App\Modules\Finance\Domain\Enum\ExpenseCategoryStatus;
use App\Modules\Finance\Infrastructure\Persistence\Model\ExpenseCategory as CategoryModel;

/** Spending headings, on Eloquent. Store-scoped on every path. */
final readonly class EloquentExpenseCategoryRepository implements ExpenseCategoryRepository
{
    /** @return list<ExpenseCategory> */
    public function forStore(string $storeId, bool $activeOnly = false): array
    {
        $query = CategoryModel::query()->where('store_id', $storeId);

        if ($activeOnly) {
            $query->where('status', ExpenseCategoryStatus::Active->value);
        }

        $rows = $query->orderBy('sort_order')->orderBy('name')->get();

        return array_values(
            $rows->map(fn (CategoryModel $row): ExpenseCategory => $this->toEntity($row))->all(),
        );
    }

    public function findInStore(string $storeId, string $categoryId): ?ExpenseCategory
    {
        $row = CategoryModel::query()
            ->where('store_id', $storeId)
            ->whereKey($categoryId)
            ->first();

        return $row === null ? null : $this->toEntity($row);
    }

    public function nameExists(string $storeId, string $nameKey, ?string $exceptId = null): bool
    {
        $query = CategoryModel::query()
            ->where('store_id', $storeId)
            ->where('name_key', $nameKey);

        if ($exceptId !== null) {
            $query->whereKeyNot($exceptId);
        }

        return $query->exists();
    }

    public function create(ExpenseCategory $category): ExpenseCategory
    {
        return $this->toEntity(CategoryModel::query()->create($this->toAttributes($category)));
    }

    public function update(string $categoryId, ExpenseCategory $category): ExpenseCategory
    {
        $row = CategoryModel::query()
            ->where('store_id', $category->storeId)
            ->whereKey($categoryId)
            ->firstOrFail();

        $row->update($this->toAttributes($category));

        return $this->toEntity($row->refresh());
    }

    /** @return array<string, mixed> */
    private function toAttributes(ExpenseCategory $category): array
    {
        return [
            'store_id' => $category->storeId,
            'name' => $category->name,
            'name_key' => $category->nameKey,
            'sort_order' => $category->sortOrder,
            'status' => $category->status->value,
        ];
    }

    private function toEntity(CategoryModel $row): ExpenseCategory
    {
        return ExpenseCategory::create(
            $row->id,
            $row->store_id,
            $row->name,
            $row->sort_order,
            $row->status,
        );
    }
}
