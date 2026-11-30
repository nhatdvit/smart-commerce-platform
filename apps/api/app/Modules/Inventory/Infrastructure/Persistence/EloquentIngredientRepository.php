<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Infrastructure\Persistence;

use App\Modules\Inventory\Domain\Contract\IngredientRepository;
use App\Modules\Inventory\Domain\Entity\Ingredient;
use App\Modules\Inventory\Domain\Enum\InventoryStatus;
use App\Modules\Inventory\Domain\ValueObject\Quantity;
use App\Modules\Inventory\Infrastructure\Persistence\Model\Ingredient as IngredientModel;
use Illuminate\Contracts\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Ingredients, on Eloquent. Store-scoped on every path. */
final readonly class EloquentIngredientRepository implements IngredientRepository
{
    private const int MAX_LIMIT = 100;

    public function findInStore(string $storeId, string $ingredientId): ?Ingredient
    {
        $row = IngredientModel::query()
            ->where('store_id', $storeId)
            ->whereKey($ingredientId)
            ->first();

        return $row === null ? null : $this->toEntity($row);
    }

    /**
     * @param  list<string>  $statuses
     * @return array{items: list<Ingredient>, next_cursor: string|null, has_more: bool}
     */
    public function paginate(
        string $storeId,
        array $statuses,
        ?string $search,
        ?string $cursor,
        int $limit,
    ): array {
        $limit = max(1, min($limit, self::MAX_LIMIT));

        $query = IngredientModel::query()->where('store_id', $storeId);

        if ($statuses !== []) {
            $query->whereIn('status', $statuses);
        }

        if ($search !== null && trim($search) !== '') {
            $needle = '%'.trim($search).'%';
            $query->where(function (Builder $scoped) use ($needle): void {
                $scoped->where('name', 'ilike', $needle)
                    ->orWhere('code', 'ilike', $needle);
            });
        }

        // Cursor over the UUIDv7 primary key: time-ordered, so "id
        // descending" is "newest first" and a page cannot shift under a
        // client that is adding ingredients.
        if ($cursor !== null && $cursor !== '') {
            $query->where('id', '<', $cursor);
        }

        $rows = $query->orderByDesc('id')->limit($limit + 1)->get();

        $hasMore = $rows->count() > $limit;
        $page = $hasMore ? $rows->take($limit) : $rows;
        $last = $page->last();

        return [
            'items' => array_values($page->map(fn (IngredientModel $row): Ingredient => $this->toEntity($row))->all()),
            'next_cursor' => $hasMore && $last instanceof IngredientModel ? $last->id : null,
            'has_more' => $hasMore,
        ];
    }

    public function nameExists(string $storeId, string $nameKey, ?string $exceptId = null): bool
    {
        return $this->liveQuery($storeId, $exceptId)->where('name_key', $nameKey)->exists();
    }

    public function codeExists(string $storeId, string $code, ?string $exceptId = null): bool
    {
        return $this->liveQuery($storeId, $exceptId)->where('code', $code)->exists();
    }

    public function create(Ingredient $ingredient): Ingredient
    {
        $row = IngredientModel::query()->create($this->toAttributes($ingredient));

        return $this->toEntity($row);
    }

    public function update(string $ingredientId, Ingredient $ingredient): Ingredient
    {
        $row = IngredientModel::query()
            ->where('store_id', $ingredient->storeId)
            ->whereKey($ingredientId)
            ->firstOrFail();

        $row->update($this->toAttributes($ingredient));

        return $this->toEntity($row->refresh());
    }

    /** @return array<string, numeric-string> */
    public function conversionsFor(string $storeId, string $ingredientId): array
    {
        $rows = DB::table('ingredient_unit_conversions')
            ->where('store_id', $storeId)
            ->where('ingredient_id', $ingredientId)
            ->get(['from_unit_id', 'base_quantity']);

        $conversions = [];

        foreach ($rows as $row) {
            /** @var numeric-string $value a NUMERIC column with a positive CHECK */
            $value = (string) $row->base_quantity;
            $conversions[(string) $row->from_unit_id] = $value;
        }

        return $conversions;
    }

    /**
     * Rows that still count for uniqueness.
     *
     * Archived ingredients keep their name and code so old receipts still
     * read correctly, which is exactly what the partial unique indexes on the
     * table express.
     *
     * @return Builder<IngredientModel>
     */
    private function liveQuery(string $storeId, ?string $exceptId): Builder
    {
        $query = IngredientModel::query()
            ->where('store_id', $storeId)
            ->where('status', '<>', InventoryStatus::Archived->value);

        if ($exceptId !== null) {
            $query->whereKeyNot($exceptId);
        }

        return $query;
    }

    /** @return array<string, mixed> */
    private function toAttributes(Ingredient $ingredient): array
    {
        return [
            'store_id' => $ingredient->storeId,
            'category_id' => $ingredient->categoryId,
            'code' => $ingredient->code,
            'name' => $ingredient->name,
            'name_key' => $ingredient->nameKey,
            'description' => $ingredient->description,
            'type' => $ingredient->type->value,
            'base_unit_id' => $ingredient->baseUnitId,
            'purchase_unit_id' => $ingredient->purchaseUnitId,
            'min_stock' => $ingredient->minStock?->value,
            'max_stock' => $ingredient->maxStock?->value,
            'shelf_life_days' => $ingredient->shelfLifeDays,
            'storage_condition' => $ingredient->storageCondition,
            'default_supplier_id' => $ingredient->defaultSupplierId,
            'image_url' => $ingredient->imageUrl,
            'status' => $ingredient->status->value,
        ];
    }

    private function toEntity(IngredientModel $row): Ingredient
    {
        return Ingredient::create(
            $row->id,
            $row->store_id,
            $row->category_id,
            $row->code,
            $row->name,
            $row->description,
            $row->type,
            $row->base_unit_id,
            $row->purchase_unit_id,
            $row->min_stock === null ? null : Quantity::fromString($row->min_stock),
            $row->max_stock === null ? null : Quantity::fromString($row->max_stock),
            $row->shelf_life_days,
            $row->storage_condition,
            $row->default_supplier_id,
            $row->image_url,
            $row->status,
        );
    }
}
