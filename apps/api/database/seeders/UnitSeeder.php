<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Inventory\Infrastructure\Persistence\Model\Unit;
use Illuminate\Database\Seeder;

/**
 * The units of measure every shop shares.
 *
 * Reference data, not demo data: these rows are a precondition for the
 * inventory module working at all, so unlike the demo catalogue they belong
 * in every environment including production (CLAUDE.md section 7 allows
 * seeding demo data only outside production - this is not that).
 *
 * Idempotent by code, so running it again after adding a unit is safe.
 *
 * Within a dimension the factors here are universal and need no shop to
 * confirm them. Across dimensions nothing is seeded, because nothing is
 * universally true: how much a "hộp" weighs depends on what is in it, and
 * that answer lives per ingredient in `ingredient_unit_conversions`.
 */
final class UnitSeeder extends Seeder
{
    /**
     * Base units first - the derived rows below reference them by code.
     *
     * @var list<array{code: string, name: string, dimension: string, base: string|null, factor: string}>
     */
    private const array UNITS = [
        // Mass. Grams are the base: Vietnamese recipes are written in grams,
        // and a base unit smaller than any realistic portion keeps conversion
        // factors whole.
        ['code' => 'g', 'name' => 'Gram', 'dimension' => 'MASS', 'base' => null, 'factor' => '1'],
        ['code' => 'kg', 'name' => 'Kilogram', 'dimension' => 'MASS', 'base' => 'g', 'factor' => '1000'],

        // Volume, on the same reasoning.
        ['code' => 'ml', 'name' => 'Mililit', 'dimension' => 'VOLUME', 'base' => null, 'factor' => '1'],
        ['code' => 'l', 'name' => 'Lít', 'dimension' => 'VOLUME', 'base' => 'ml', 'factor' => '1000'],

        /*
         * Counts. Each is its OWN base, with a factor of 1, because counts
         * are not interchangeable: a "quả" is not a "cái" and neither is a
         * "khay". Anything that relates two of them - a tray holds thirty
         * eggs - is a fact about one ingredient, never about trays.
         */
        ['code' => 'cai', 'name' => 'Cái', 'dimension' => 'COUNT', 'base' => null, 'factor' => '1'],
        ['code' => 'qua', 'name' => 'Quả', 'dimension' => 'COUNT', 'base' => null, 'factor' => '1'],
        ['code' => 'goi', 'name' => 'Gói', 'dimension' => 'COUNT', 'base' => null, 'factor' => '1'],
        ['code' => 'hop', 'name' => 'Hộp', 'dimension' => 'COUNT', 'base' => null, 'factor' => '1'],
        ['code' => 'chai', 'name' => 'Chai', 'dimension' => 'COUNT', 'base' => null, 'factor' => '1'],
        ['code' => 'lon', 'name' => 'Lon', 'dimension' => 'COUNT', 'base' => null, 'factor' => '1'],
        ['code' => 'tui', 'name' => 'Túi', 'dimension' => 'COUNT', 'base' => null, 'factor' => '1'],
        ['code' => 'khay', 'name' => 'Khay', 'dimension' => 'COUNT', 'base' => null, 'factor' => '1'],
        ['code' => 'suat', 'name' => 'Suất', 'dimension' => 'COUNT', 'base' => null, 'factor' => '1'],
        ['code' => 'bo', 'name' => 'Bó', 'dimension' => 'COUNT', 'base' => null, 'factor' => '1'],
    ];

    public function run(): void
    {
        /** @var array<string, string> $idsByCode */
        $idsByCode = [];

        foreach (self::UNITS as $unit) {
            $row = Unit::query()->firstOrCreate(
                ['code' => $unit['code']],
                [
                    'name' => $unit['name'],
                    'dimension' => $unit['dimension'],
                    'base_unit_id' => $unit['base'] === null ? null : $idsByCode[$unit['base']],
                    'factor_to_base' => $unit['factor'],
                ],
            );

            $idsByCode[$unit['code']] = $row->id;
        }
    }
}
