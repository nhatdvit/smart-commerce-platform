<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Infrastructure\Persistence\Model;

use App\Modules\Catalog\Domain\Enum\CatalogStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Row mapper for `modifier_options`.
 *
 * `price_delta_amount` and `cost_price_amount` are BIGINT whole dong and are
 * read as ints, never floats (CLAUDE.md section 6).
 *
 * @property string $id
 * @property string $store_id
 * @property string $modifier_group_id
 * @property string $name
 * @property string $name_key
 * @property int $price_delta_amount
 * @property int|null $cost_price_amount
 * @property string $currency
 * @property bool $is_available
 * @property CatalogStatus $status
 * @property int $sort_order
 */
final class ModifierOption extends Model
{
    /** @use HasFactory<\Database\Factories\ModifierOptionFactory> */
    use HasFactory, HasUuids;

    protected $table = 'modifier_options';

    protected $fillable = [
        'store_id',
        'modifier_group_id',
        'name',
        'name_key',
        'price_delta_amount',
        'cost_price_amount',
        'currency',
        'is_available',
        'status',
        'sort_order',
    ];

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }

    /** @return BelongsTo<ModifierGroup, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(ModifierGroup::class, 'modifier_group_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            // Integers, so arithmetic stays exact. A float cast here would
            // reintroduce the rounding bug the money rules exist to prevent.
            'price_delta_amount' => 'integer',
            // Nullable, and the null matters: "nobody has said what this
            // costs" is a real state, and it is not zero.
            'cost_price_amount' => 'integer',
            'is_available' => 'boolean',
            'status' => CatalogStatus::class,
            'sort_order' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
