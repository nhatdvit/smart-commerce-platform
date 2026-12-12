<?php

declare(strict_types=1);

use App\Modules\Inventory\Domain\ValueObject\Quantity;
use App\Modules\Inventory\Domain\ValueObject\StockLevel;
use App\Modules\Inventory\Domain\ValueObject\UnitCost;
use App\Shared\Domain\ValueObject\Money;

/*
 * The arithmetic the whole costing module rests on, with no database and no
 * framework.
 *
 * Every figure a shop sees - what a dish costs to make, what the shelf is
 * worth, what the gross margin was - is this arithmetic repeated. CLAUDE.md
 * section 12 requires a unit test for every money calculation; this file is
 * that requirement for quantities and ratios as well, because a quantity bug
 * becomes a money bug one multiplication later.
 */

// ------------------------------------------------------------------ Quantity

it('keeps decimal quantities exact where a float would not', function (): void {
    $tenth = Quantity::fromString('0.1');
    $fifth = Quantity::fromString('0.2');

    // 0.1 + 0.2 === 0.3 is false in binary floating point. It must be true here.
    expect($tenth->plus($fifth)->value)->toBe('0.3000');
});

it('reads and normalises the persistence representation', function (string $input, string $expected): void {
    expect(Quantity::fromString($input)->value)->toBe($expected);
})->with([
    ['1', '1.0000'],
    ['1.5', '1.5000'],
    ['0.25', '0.2500'],
    ['-3.75', '-3.7500'],
    ['  2.5  ', '2.5000'],
    ['1000.0001', '1000.0001'],
]);

it('refuses input a stock ledger should never see', function (string $input): void {
    expect(fn (): Quantity => Quantity::fromString($input))
        ->toThrow(InvalidArgumentException::class);
})->with([
    'exponent notation' => ['1e3'],
    'not a number' => ['abc'],
    'empty' => [''],
    'precision we would silently drop' => ['0.00001'],
    'too large for NUMERIC(18,4)' => ['999999999999999'],
]);

it('rounds half up in both directions rather than truncating', function (): void {
    // Truncation biases every movement the same way, so a shelf drifts down
    // forever. Half-up is the module's one rounding policy.
    expect(Quantity::round('1.00005', 4))->toBe('1.0001')
        ->and(Quantity::round('-1.00005', 4))->toBe('-1.0001')
        ->and(Quantity::round('1.00004', 4))->toBe('1.0000');
});

it('converts between units without losing a digit per step', function (): void {
    // 2 kg at 1000 g per kg
    expect(Quantity::fromString('2')->scaledBy('1000')->value)->toBe('2000.0000');
    // 1 tray of 30 eggs
    expect(Quantity::fromString('1')->scaledBy('30')->value)->toBe('30.0000');
    // 380 g per tin, three tins
    expect(Quantity::fromString('3')->scaledBy('380')->value)->toBe('1140.0000');
});

it('knows which way it points', function (): void {
    expect(Quantity::fromString('-2')->isNegative())->toBeTrue()
        ->and(Quantity::fromString('-2')->abs()->value)->toBe('2.0000')
        ->and(Quantity::fromString('2')->negated()->value)->toBe('-2.0000')
        ->and(Quantity::zero()->isZero())->toBeTrue();
});

// ------------------------------------------------------------------ UnitCost

it('holds a unit cost that does not exist in whole dong', function (): void {
    // 300.000d for 7 kg. This is the number the whole NUMERIC decision exists
    // for: as a whole-dong integer it would be 42.857, and the 0,142857 lost
    // on every kilo would compound through every issue from the shelf.
    $cost = UnitCost::fromTotalAndQuantity(Money::vnd(300_000), Quantity::fromString('7'));

    expect($cost->value)->toBe('42857.142857');
});

it('rounds to money exactly once, at the boundary', function (): void {
    $cost = UnitCost::fromTotalAndQuantity(Money::vnd(300_000), Quantity::fromString('7'));

    // Seven kilos back out again is the whole 300.000d, not 7 x a rounded
    // 42.857d (which would be 299.999d).
    expect($cost->costOf(Quantity::fromString('7'))->amount)->toBe(300_000);
});

it('refuses to derive a unit cost from nothing', function (): void {
    expect(fn (): UnitCost => UnitCost::fromTotalAndQuantity(Money::vnd(1000), Quantity::zero()))
        ->toThrow(InvalidArgumentException::class)
        ->and(fn (): UnitCost => UnitCost::fromTotalAndQuantity(Money::vnd(1000), Quantity::fromString('-5')))
        ->toThrow(InvalidArgumentException::class);
});

// ---------------------------------------------------------------- StockLevel

it('computes the moving weighted average over several purchases', function (): void {
    // The worked example from the approved specification:
    //   5 kg @ 100.000d  +  3 kg @ 110.000d  +  2 kg @ 120.000d
    //   = 10 kg worth 1.070.000d = 107.000d/kg
    $level = StockLevel::empty()
        ->receive(Quantity::fromString('5'), Money::vnd(500_000))
        ->receive(Quantity::fromString('3'), Money::vnd(330_000))
        ->receive(Quantity::fromString('2'), Money::vnd(240_000));

    expect($level->quantity->value)->toBe('10.0000')
        ->and($level->averageUnitCost->value)->toBe('107000.000000')
        ->and($level->value()->amount)->toBe(1_070_000);
});

it('leaves the average alone when stock is issued', function (): void {
    // That is what "weighted average" means: selling does not make the
    // remaining stock cheaper or dearer.
    $level = StockLevel::empty()
        ->receive(Quantity::fromString('10'), Money::vnd(1_070_000))
        ->issue(Quantity::fromString('4'));

    expect($level->quantity->value)->toBe('6.0000')
        ->and($level->averageUnitCost->value)->toBe('107000.000000')
        ->and($level->value()->amount)->toBe(642_000);
});

it('survives an uneven average without drifting', function (): void {
    // 7 kg for 300.000d, then 3 kg for 100.000d.
    // (300.000 + 100.000) / 10 = 40.000d/kg exactly.
    $level = StockLevel::empty()
        ->receive(Quantity::fromString('7'), Money::vnd(300_000))
        ->receive(Quantity::fromString('3'), Money::vnd(100_000));

    expect($level->averageUnitCost->value)->toBe('40000.000000')
        ->and($level->value()->amount)->toBe(400_000);
});

it('does not invent an average for a shelf that has gone negative', function (): void {
    // Negative stock is allowed by design: ordering is never blocked for want
    // of ingredients, so a wrong recipe or an unentered delivery shows up
    // here. It must not corrupt the cost of what arrives next.
    $level = StockLevel::empty()
        ->receive(Quantity::fromString('2'), Money::vnd(200_000))
        ->issue(Quantity::fromString('5'));

    expect($level->quantity->value)->toBe('-3.0000')
        ->and($level->averageUnitCost->value)->toBe('100000.000000');

    // Receiving onto a negative shelf takes the incoming cost rather than
    // averaging against a holding that is not there.
    $restocked = $level->receive(Quantity::fromString('10'), Money::vnd(1_200_000));

    expect($restocked->quantity->value)->toBe('7.0000')
        ->and($restocked->averageUnitCost->value)->toBe('120000.000000');
});

it('keeps the last known cost when the shelf empties exactly', function (): void {
    $level = StockLevel::empty()
        ->receive(Quantity::fromString('5'), Money::vnd(500_000))
        ->issue(Quantity::fromString('5'));

    expect($level->quantity->isZero())->toBeTrue()
        ->and($level->averageUnitCost->value)->toBe('100000.000000')
        ->and($level->value()->amount)->toBe(0);
});

it('values a negative shelf as a negative amount', function (): void {
    $level = StockLevel::empty()
        ->receive(Quantity::fromString('1'), Money::vnd(50_000))
        ->issue(Quantity::fromString('3'));

    expect($level->quantity->value)->toBe('-2.0000')
        ->and($level->value()->amount)->toBe(-100_000);
});
