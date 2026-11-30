<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Infrastructure\Persistence\Model;

use App\Modules\Inventory\Domain\Enum\UnitDimension;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Row mapper for `units`.
 *
 * Global reference data, so this is the one model in the module without a
 * store id. What a unit MEANS lives in Domain\Entity\UnitOfMeasure.
 *
 * @property string $id
 * @property string $code
 * @property string $name
 * @property UnitDimension $dimension
 * @property string|null $base_unit_id
 * @property string $factor_to_base
 */
final class Unit extends Model
{
    use HasUuids;

    protected $table = 'units';

    protected $fillable = ['code', 'name', 'dimension', 'base_unit_id', 'factor_to_base'];

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'dimension' => UnitDimension::class,
            // Deliberately NOT cast to float or decimal: the factor is read
            // as the exact decimal string bcmath needs. A float cast here
            // would undo the whole point of storing NUMERIC.
            'factor_to_base' => 'string',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
