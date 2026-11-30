<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Infrastructure\Persistence\Model;

use App\Modules\Inventory\Domain\Enum\IngredientType;
use App\Modules\Inventory\Domain\Enum\InventoryStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Row mapper for `ingredients`.
 *
 * Quantities are cast to string, never to float: they are NUMERIC in
 * PostgreSQL and decimal strings in PHP, and a float cast anywhere on that
 * path reintroduces exactly the drift the NUMERIC columns exist to prevent.
 *
 * @property string $id
 * @property string $store_id
 * @property string|null $category_id
 * @property string $code
 * @property string $name
 * @property string $name_key
 * @property string|null $description
 * @property IngredientType $type
 * @property string $base_unit_id
 * @property string|null $purchase_unit_id
 * @property string|null $min_stock
 * @property string|null $max_stock
 * @property int|null $shelf_life_days
 * @property string|null $storage_condition
 * @property string|null $default_supplier_id
 * @property string|null $image_url
 * @property InventoryStatus $status
 */
final class Ingredient extends Model
{
    use HasUuids;

    protected $table = 'ingredients';

    protected $fillable = [
        'store_id', 'category_id', 'code', 'name', 'name_key', 'description',
        'type', 'base_unit_id', 'purchase_unit_id', 'min_stock', 'max_stock',
        'shelf_life_days', 'storage_condition', 'default_supplier_id',
        'image_url', 'status',
    ];

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'type' => IngredientType::class,
            'status' => InventoryStatus::class,
            'min_stock' => 'string',
            'max_stock' => 'string',
            'shelf_life_days' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
