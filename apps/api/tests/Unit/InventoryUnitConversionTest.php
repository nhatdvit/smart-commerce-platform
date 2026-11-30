<?php

declare(strict_types=1);

use App\Modules\Inventory\Domain\Entity\Ingredient;
use App\Modules\Inventory\Domain\Entity\UnitOfMeasure;
use App\Modules\Inventory\Domain\Enum\IngredientType;
use App\Modules\Inventory\Domain\Enum\InventoryStatus;
use App\Modules\Inventory\Domain\Enum\UnitDimension;
use App\Modules\Inventory\Domain\Service\UnitConverter;
use App\Modules\Inventory\Domain\ValueObject\Quantity;
use App\Shared\Domain\Exception\BusinessRuleViolation;

/*
 * Unit conversion and the ingredient's own rules, with no database.
 *
 * "Buy in kilos, cook in grams" is the single most common shape of a food
 * cost error, so the conversion has its own tests rather than being covered
 * incidentally by a receipt test.
 */

function unit(string $id, string $code, UnitDimension $dim, ?string $baseId = null, string $factor = '1'): UnitOfMeasure
{
    return UnitOfMeasure::create($id, $code, strtoupper($code), $dim, $baseId, $factor);
}

$gram = unit('u-g', 'g', UnitDimension::Mass);
$kilo = unit('u-kg', 'kg', UnitDimension::Mass, 'u-g', '1000');
$milli = unit('u-ml', 'ml', UnitDimension::Volume);
$litre = unit('u-l', 'l', UnitDimension::Volume, 'u-ml', '1000');
$piece = unit('u-cai', 'cai', UnitDimension::Count);
$tray = unit('u-khay', 'khay', UnitDimension::Count);

it('converts within a dimension using the universal factor', function () use ($gram, $kilo): void {
    $converter = new UnitConverter;

    // 2 kg of pork, stocked in grams
    expect($converter->toBase(Quantity::fromString('2'), $kilo, $gram)->value)->toBe('2000.0000');
    // 1,5 litres of stock, held in millilitres
    expect($converter->toBase(Quantity::fromString('0.25'), $kilo, $gram)->value)->toBe('250.0000');
});

it('converts the other way, into a derived base unit', function () use ($gram, $kilo): void {
    $converter = new UnitConverter;

    // An ingredient whose base unit is the kilo, bought in grams
    expect($converter->toBase(Quantity::fromString('500'), $gram, $kilo)->value)->toBe('0.5000');
});

it('converts volume the same way', function () use ($milli, $litre): void {
    $converter = new UnitConverter;

    expect($converter->toBase(Quantity::fromString('1.5'), $litre, $milli)->value)->toBe('1500.0000');
});

it('passes a quantity through untouched when the units already match', function () use ($gram): void {
    $converter = new UnitConverter;

    expect($converter->toBase(Quantity::fromString('250'), $gram, $gram)->value)->toBe('250.0000');
});

it('refuses to guess a factor across dimensions', function () use ($gram, $piece): void {
    $converter = new UnitConverter;

    // How many grams is "one piece"? Nothing universal can answer that, and
    // guessing would mis-cost every dish that uses this ingredient.
    expect(fn (): Quantity => $converter->toBase(Quantity::fromString('3'), $piece, $gram))
        ->toThrow(BusinessRuleViolation::class);
});

it('uses a per-ingredient conversion to cross dimensions', function () use ($gram, $tray): void {
    // "One tray of these eggs is 1800 g."
    $converter = new UnitConverter(['u-khay' => '1800']);

    expect($converter->toBase(Quantity::fromString('2'), $tray, $gram)->value)->toBe('3600.0000');
});

it('lets a per-ingredient conversion override the universal factor', function () use ($gram, $kilo): void {
    // A shop whose supplier sells a short "kilo" of 900 g means it.
    $converter = new UnitConverter(['u-kg' => '900']);

    expect($converter->toBase(Quantity::fromString('2'), $kilo, $gram)->value)->toBe('1800.0000');
});

// --------------------------------------------------------------- Ingredient

function anIngredient(?Quantity $min = null, ?Quantity $max = null, string $code = 'THIT-GA'): Ingredient
{
    return Ingredient::create(
        null, 'store-1', null, $code, 'Thịt gà', null,
        IngredientType::Raw, 'u-g', null, $min, $max, null, null, null, null,
        InventoryStatus::Active,
    );
}

it('normalises the name and folds a comparison key across the alphabet', function (): void {
    $ingredient = Ingredient::create(
        null, 'store-1', null, 'thit-ga', '  Thịt   Gà  ', null,
        IngredientType::Raw, 'u-g', null, null, null, null, null, null, null,
        InventoryStatus::Active,
    );

    expect($ingredient->name)->toBe('Thịt Gà')
        ->and($ingredient->nameKey)->toBe('thịt gà')
        ->and($ingredient->code)->toBe('THIT-GA');
});

it('refuses an ingredient a shop could not identify', function (): void {
    expect(fn (): Ingredient => anIngredient(code: 'a b c'))->toThrow(BusinessRuleViolation::class);
});

it('refuses stock thresholds that contradict each other', function (): void {
    expect(fn (): Ingredient => anIngredient(
        Quantity::fromString('10'),
        Quantity::fromString('5'),
    ))->toThrow(BusinessRuleViolation::class);

    expect(fn (): Ingredient => anIngredient(Quantity::fromString('-1')))
        ->toThrow(BusinessRuleViolation::class);
});

it('warns only when the shop has said what low means', function (): void {
    $withThreshold = anIngredient(Quantity::fromString('500'));
    $without = anIngredient();

    expect($withThreshold->isLow(Quantity::fromString('500')))->toBeTrue()
        ->and($withThreshold->isLow(Quantity::fromString('501')))->toBeFalse()
        // Silence is the honest answer when nobody set a minimum.
        ->and($without->isLow(Quantity::zero()))->toBeFalse();
});
