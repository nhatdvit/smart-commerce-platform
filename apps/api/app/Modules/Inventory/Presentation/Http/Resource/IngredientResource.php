<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Presentation\Http\Resource;

use App\Modules\Inventory\Domain\Entity\Ingredient;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The `Ingredient` schema.
 *
 * Carries no stock figure and no cost. What is on the shelf belongs to the
 * ledger, and a client that wants both asks for both - which keeps this
 * resource from becoming a second, staler answer to "how much is there?".
 *
 * @property-read Ingredient $resource
 */
final class IngredientResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $ingredient = $this->resource;

        return [
            'id' => $ingredient->id,
            'store_id' => $ingredient->storeId,
            'category_id' => $ingredient->categoryId,
            'code' => $ingredient->code,
            'name' => $ingredient->name,
            'description' => $ingredient->description,
            'type' => $ingredient->type->value,
            'base_unit_id' => $ingredient->baseUnitId,
            'purchase_unit_id' => $ingredient->purchaseUnitId,
            // Decimal strings, not JSON numbers - see UnitResource.
            'min_stock' => $ingredient->minStock?->value,
            'max_stock' => $ingredient->maxStock?->value,
            'shelf_life_days' => $ingredient->shelfLifeDays,
            'storage_condition' => $ingredient->storageCondition,
            'default_supplier_id' => $ingredient->defaultSupplierId,
            'image_url' => $ingredient->imageUrl,
            'status' => $ingredient->status->value,
        ];
    }
}
