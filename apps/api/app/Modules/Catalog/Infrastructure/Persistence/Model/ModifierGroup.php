<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Infrastructure\Persistence\Model;

use App\Modules\Catalog\Domain\Enum\CatalogStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Row mapper for `modifier_groups`.
 *
 * @property string $id
 * @property string $store_id
 * @property string $name
 * @property string $name_key
 * @property string|null $help_text
 * @property int $min_select
 * @property int|null $max_select
 * @property CatalogStatus $status
 * @property int $sort_order
 * @property \Illuminate\Database\Eloquent\Collection<int, ModifierOption> $options
 */
final class ModifierGroup extends Model
{
    /** @use HasFactory<\Database\Factories\ModifierGroupFactory> */
    use HasFactory, HasUuids;

    protected $table = 'modifier_groups';

    protected $fillable = [
        'store_id',
        'name',
        'name_key',
        'help_text',
        'min_select',
        'max_select',
        'status',
        'sort_order',
    ];

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }

    /**
     * Every query starts store-scoped.
     *
     * @param  Builder<$this>  $query
     * @return Builder<$this>
     */
    public function scopeInStore(Builder $query, string $storeId): Builder
    {
        return $query->where('store_id', $storeId);
    }

    /** @return HasMany<ModifierOption, $this> */
    public function options(): HasMany
    {
        return $this->hasMany(ModifierOption::class);
    }

    /** @return BelongsToMany<Product, $this> */
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'product_modifier_groups');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'min_select' => 'integer',
            'max_select' => 'integer',
            'status' => CatalogStatus::class,
            'sort_order' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
