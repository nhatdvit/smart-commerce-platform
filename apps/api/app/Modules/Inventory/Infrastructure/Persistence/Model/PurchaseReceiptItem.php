<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Infrastructure\Persistence\Model;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Row mapper for `purchase_receipt_items`.
 *
 * `quantity`, `unit_price` and `base_quantity` are NUMERIC and stay strings;
 * `line_total_amount` and `landed_cost_amount` are money and stay integers.
 * The split is the whole point of the costing design, so the casts say it
 * explicitly rather than leaving it to whatever PDO returns.
 *
 * @property string $id
 * @property string $store_id
 * @property string $receipt_id
 * @property string $ingredient_id
 * @property string $quantity
 * @property string $unit_id
 * @property string $unit_price
 * @property int $line_total_amount
 * @property string|null $base_quantity
 * @property int|null $landed_cost_amount
 * @property int $sort_order
 */
final class PurchaseReceiptItem extends Model
{
    use HasUuids;

    protected $table = 'purchase_receipt_items';

    protected $fillable = [
        'store_id', 'receipt_id', 'ingredient_id', 'quantity', 'unit_id',
        'unit_price', 'line_total_amount', 'base_quantity', 'landed_cost_amount',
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
            'quantity' => 'string',
            'unit_price' => 'string',
            'base_quantity' => 'string',
            'line_total_amount' => 'integer',
            'landed_cost_amount' => 'integer',
            'sort_order' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
