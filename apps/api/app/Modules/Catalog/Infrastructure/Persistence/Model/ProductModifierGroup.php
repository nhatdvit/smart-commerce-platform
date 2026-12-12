<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Infrastructure\Persistence\Model;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Row mapper for `product_modifier_groups`: which questions a dish asks.
 *
 * A model of its own rather than an anonymous pivot, because the row carries
 * its own `sort_order` - a bánh mì asks for the filling before the extras -
 * and a store id the composite foreign keys need.
 *
 * @property string $id
 * @property string $store_id
 * @property string $product_id
 * @property string $modifier_group_id
 * @property int $sort_order
 */
final class ProductModifierGroup extends Model
{
    use HasUuids;

    protected $table = 'product_modifier_groups';

    protected $fillable = [
        'store_id',
        'product_id',
        'modifier_group_id',
        'sort_order',
    ];

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
