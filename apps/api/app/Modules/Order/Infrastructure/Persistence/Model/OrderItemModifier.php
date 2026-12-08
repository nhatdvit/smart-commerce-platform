<?php

declare(strict_types=1);

namespace App\Modules\Order\Infrastructure\Persistence\Model;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Row mapper for `order_item_modifiers`.
 *
 * A snapshot on the same terms as its parent line: there is deliberately no
 * relation to `modifier_options` for reading the name from, because joining
 * the catalogue would make yesterday's receipt change when a topping is
 * renamed (CLAUDE.md section 6). The ids are kept for reporting only.
 *
 * `unit_price_amount` is per unit of the PARENT LINE, not per order.
 *
 * @property string $id
 * @property string $store_id
 * @property string $order_item_id
 * @property string|null $modifier_group_id
 * @property string|null $modifier_option_id
 * @property string $group_name
 * @property string $option_name
 * @property int $unit_price_amount
 * @property int|null $unit_cost_amount
 * @property string $currency
 * @property int $sort_order
 */
final class OrderItemModifier extends Model
{
    use HasUuids;

    protected $table = 'order_item_modifiers';

    protected $fillable = [
        'store_id',
        'order_item_id',
        'modifier_group_id',
        'modifier_option_id',
        'group_name',
        'option_name',
        'unit_price_amount',
        'unit_cost_amount',
        'currency',
        'sort_order',
    ];

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }

    /** @return BelongsTo<OrderItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class, 'order_item_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'unit_price_amount' => 'integer',
            // Nullable: a topping sold before anyone recorded what it costs
            // has an unknown cost, which is not the same as a zero one.
            'unit_cost_amount' => 'integer',
            'sort_order' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
