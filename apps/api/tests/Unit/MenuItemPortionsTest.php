<?php

declare(strict_types=1);

use App\Modules\Menu\Domain\Entity\MenuItem;
use App\Shared\Domain\Exception\BusinessRuleViolation;
use App\Shared\Domain\ValueObject\Money;
use App\Shared\Presentation\Http\ErrorCode;

/*
 * Counting a dish down when it is ordered and back up when the order is
 * cancelled. The rules live on the entity so they can be asserted without a
 * database; the row locking that makes them safe under concurrency is covered
 * by the checkout feature tests.
 */

const PORTIONS_VARIANT = '01930000-0000-7000-8000-000000000002';

function countedItem(int $left, ?int $capacity, bool $available = true): MenuItem
{
    return MenuItem::create(null, PORTIONS_VARIANT, Money::vnd(30_000), $available, $left, $capacity);
}

it('takes portions off a counted item', function (): void {
    $after = countedItem(20, 20)->withPortionsTaken(3);

    expect($after->availableQuantity)->toBe(17)
        ->and($after->dailyCapacity)->toBe(20)
        ->and($after->isAvailable)->toBeTrue();
});

it('marks an item sold out when its last portion is taken', function (): void {
    $after = countedItem(2, 20)->withPortionsTaken(2);

    expect($after->availableQuantity)->toBe(0)
        ->and($after->isAvailable)->toBeFalse();
});

it('refuses to take more portions than are left, and says how many are', function (): void {
    $attempt = static fn (): MenuItem => countedItem(2, 20)->withPortionsTaken(3);

    expect($attempt)->toThrow(function (BusinessRuleViolation $e): void {
        expect($e->errorCode)->toBe(ErrorCode::OutOfStock)
            ->and(json_encode($e->details, JSON_UNESCAPED_UNICODE))->toContain('chỉ còn 2 suất');
    });
});

it('refuses to take from an item staff switched off', function (): void {
    $attempt = static fn (): MenuItem => countedItem(5, 20, available: false)->withPortionsTaken(1);

    expect($attempt)->toThrow(BusinessRuleViolation::class);
});

it('leaves an uncounted item exactly as it is', function (): void {
    $bottle = MenuItem::create(null, PORTIONS_VARIANT, Money::vnd(12_000));

    expect($bottle->isCounted())->toBeFalse()
        ->and($bottle->withPortionsTaken(40))->toBe($bottle)
        ->and($bottle->withPortionsGivenBack(40))->toBe($bottle);
});

it('hands portions back and puts a sold-out item back on sale', function (): void {
    $soldOut = countedItem(0, 20, available: false);

    $after = $soldOut->withPortionsGivenBack(2);

    expect($after->availableQuantity)->toBe(2)
        ->and($after->isAvailable)->toBeTrue();
});

it('never hands back more than was prepared', function (): void {
    // The kitchen wrote a fresh sheet after the order was placed: 20 of 20.
    $after = countedItem(19, 20)->withPortionsGivenBack(5);

    expect($after->availableQuantity)->toBe(20);
});

it('keeps an item off sale that staff switched off by hand while portions remained', function (): void {
    $after = countedItem(5, 20, available: false)->withPortionsGivenBack(2);

    expect($after->availableQuantity)->toBe(7)
        ->and($after->isAvailable)->toBeFalse();
});

it('returns an item with no recorded capacity to a plain count', function (): void {
    $after = MenuItem::create(null, PORTIONS_VARIANT, Money::vnd(30_000), true, 3, null)->withPortionsGivenBack(4);

    expect($after->availableQuantity)->toBe(7);
});
