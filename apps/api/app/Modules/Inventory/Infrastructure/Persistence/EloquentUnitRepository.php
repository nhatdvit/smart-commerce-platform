<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Infrastructure\Persistence;

use App\Modules\Inventory\Domain\Contract\UnitRepository;
use App\Modules\Inventory\Domain\Entity\UnitOfMeasure;
use App\Modules\Inventory\Infrastructure\Persistence\Model\Unit as UnitModel;

/** Units of measure, on Eloquent. Global reference data, so no store scope. */
final readonly class EloquentUnitRepository implements UnitRepository
{
    public function find(string $unitId): ?UnitOfMeasure
    {
        $row = UnitModel::query()->find($unitId);

        return $row === null ? null : $this->toEntity($row);
    }

    /** @return list<UnitOfMeasure> */
    public function all(): array
    {
        /** @var list<UnitOfMeasure> $units */
        $units = UnitModel::query()
            ->orderBy('dimension')
            ->orderBy('code')
            ->get()
            ->map(fn (UnitModel $row): UnitOfMeasure => $this->toEntity($row))
            ->values()
            ->all();

        return $units;
    }

    /**
     * @param  list<string>  $unitIds
     * @return array<string, UnitOfMeasure>
     */
    public function findMany(array $unitIds): array
    {
        if ($unitIds === []) {
            return [];
        }

        $found = [];

        // One query for every unit a receipt touches, rather than one per
        // line (CLAUDE.md section 10).
        foreach (UnitModel::query()->whereIn('id', array_unique($unitIds))->get() as $row) {
            $found[$row->id] = $this->toEntity($row);
        }

        return $found;
    }

    private function toEntity(UnitModel $row): UnitOfMeasure
    {
        /** @var numeric-string $factor a NUMERIC column and a CHECK constraint guarantee it */
        $factor = $row->factor_to_base;

        return UnitOfMeasure::create(
            $row->id,
            $row->code,
            $row->name,
            $row->dimension,
            $row->base_unit_id,
            $factor,
        );
    }
}
