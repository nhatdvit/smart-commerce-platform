<?php

declare(strict_types=1);

use App\Modules\Finance\Domain\ValueObject\AllocationPeriod;
use App\Shared\Domain\Exception\BusinessRuleViolation;
use App\Shared\Domain\ValueObject\Money;
use Carbon\CarbonImmutable;

/*
 * Spreading an expense over days. The rounding rule is the only thing holding
 * the total together, so it is proved here without a database.
 */

function civilDay(string $date): CarbonImmutable
{
    return CarbonImmutable::parse($date, 'UTC');
}

function december(): AllocationPeriod
{
    return AllocationPeriod::between(civilDay('2026-12-01'), civilDay('2026-12-31'));
}

it('returns the whole amount for a window covering the whole period', function (): void {
    $share = december()->shareWithin(Money::vnd(10_000_000), civilDay('2026-11-01'), civilDay('2027-01-31'));

    expect($share->amount)->toBe(10_000_000);
});

it('charges one day its share and leaves the remainder to the last day', function (): void {
    $amount = Money::vnd(10_000_000);

    expect(december()->shareWithin($amount, civilDay('2026-12-02'), civilDay('2026-12-02'))->amount)->toBe(322_580)
        ->and(december()->shareWithin($amount, civilDay('2026-12-31'), civilDay('2026-12-31'))->amount)->toBe(322_600);
});

it('loses nothing when the period is read as separate windows', function (): void {
    $amount = Money::vnd(10_000_000);

    $first = december()->shareWithin($amount, civilDay('2026-12-01'), civilDay('2026-12-10'));
    $rest = december()->shareWithin($amount, civilDay('2026-12-11'), civilDay('2026-12-31'));

    expect($first->plus($rest)->amount)->toBe(10_000_000);
});

it('charges nothing outside the period', function (): void {
    $share = december()->shareWithin(Money::vnd(10_000_000), civilDay('2027-01-01'), civilDay('2027-01-31'));

    expect($share->amount)->toBe(0);
});

it('refuses a period that ends before it starts', function (): void {
    AllocationPeriod::between(civilDay('2026-12-02'), civilDay('2026-12-01'));
})->throws(BusinessRuleViolation::class);
