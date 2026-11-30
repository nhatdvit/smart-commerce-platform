<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Infrastructure\Persistence\Model;

use App\Modules\Inventory\Domain\Enum\MovementType;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Row mapper for `inventory_movements`.
 *
 * Append-only: this model deliberately has no update path in any repository.
 * A correction is another movement, so the shelf can always be explained by
 * replaying the rows that produced it (CLAUDE.md section 7).
 *
 * @property string $id
 * @property string $store_id
 * @property string $ingredient_id
 * @property MovementType $type
 * @property string $quantity
 * @property string $unit_cost
 * @property int $total_cost_amount
 * @property string $balance_after
 * @property string $average_unit_cost_after
 * @property string|null $reference_type
 * @property string|null $reference_id
 * @property string|null $actor_id
 * @property string|null $note
 * @property \Carbon\CarbonImmutable $occurred_at
 */
final class InventoryMovement extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'inventory_movements';

    protected $fillable = [
        'store_id', 'ingredient_id', 'type', 'quantity', 'unit_cost',
        'total_cost_amount', 'balance_after', 'average_unit_cost_after',
        'reference_type', 'reference_id', 'actor_id', 'note', 'occurred_at',
    ];

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'type' => MovementType::class,
            'quantity' => 'string',
            'unit_cost' => 'string',
            'balance_after' => 'string',
            'average_unit_cost_after' => 'string',
            'total_cost_amount' => 'integer',
            'occurred_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}
