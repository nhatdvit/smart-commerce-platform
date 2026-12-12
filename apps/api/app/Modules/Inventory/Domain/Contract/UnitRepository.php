<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Domain\Contract;

use App\Modules\Inventory\Domain\Entity\UnitOfMeasure;

/**
 * Persistence seam for units of measure.
 *
 * No store id anywhere: units are global reference data, because a kilogram
 * means the same thing in every shop.
 */
interface UnitRepository
{
    public function find(string $unitId): ?UnitOfMeasure;

    /** @return list<UnitOfMeasure> */
    public function all(): array;

    /**
     * Several at once, keyed by id.
     *
     * Posting a receipt needs the unit of every line plus the base unit of
     * every ingredient on it. Fetching them one at a time would be a query
     * per line (CLAUDE.md section 10 forbids N+1).
     *
     * @param  list<string>  $unitIds
     * @return array<string, UnitOfMeasure>
     */
    public function findMany(array $unitIds): array;
}
