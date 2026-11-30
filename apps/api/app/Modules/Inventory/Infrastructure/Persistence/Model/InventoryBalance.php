<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Infrastructure\Persistence\Model;

use Illuminate\Database\Eloquent\Model;

/**
 * Row mapper for `inventory_balances`.
 *
 * A cache of the ledger, kept in the same transaction as the movement that
 * changed it. The ledger is the authority: if these two ever disagree, this
 * row is the one that is wrong.
 *
 * Keyed by ingredient rather than by a surrogate id - there is exactly one
 * balance per ingredient, and a surrogate key would allow a second.
 *
 * @property string $ingredient_id
 * @property string $store_id
 * @property string $quantity
 * @property int $value_amount
 * @property string $average_unit_cost
 */
final class InventoryBalance extends Model
{
    protected $table = 'inventory_balances';

    protected $primaryKey = 'ingredient_id';

    public $incrementing = false;

    protected $keyType = 'string';

    /** The table carries `updated_at` only; there is no row-creation moment worth recording. */
    public const UPDATED_AT = 'updated_at';

    public const CREATED_AT = null;

    protected $fillable = [
        'ingredient_id', 'store_id', 'quantity', 'value_amount', 'average_unit_cost',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'quantity' => 'string',
            'average_unit_cost' => 'string',
            'value_amount' => 'integer',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
