<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Presentation\Http\Resource;

use App\Modules\Inventory\Domain\Entity\UnitOfMeasure;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The `Unit` schema.
 *
 * `factor_to_base` goes out as a decimal string, like every other exact
 * number in this module: a JSON number would be parsed as a float by most
 * clients, which is the one thing the NUMERIC columns exist to avoid.
 *
 * @property-read UnitOfMeasure $resource
 */
final class UnitResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $unit = $this->resource;

        return [
            'id' => $unit->id,
            'code' => $unit->code,
            'name' => $unit->name,
            'dimension' => $unit->dimension->value,
            'base_unit_id' => $unit->baseUnitId,
            'factor_to_base' => $unit->factorToBase,
            'is_base' => $unit->isBase(),
        ];
    }
}
