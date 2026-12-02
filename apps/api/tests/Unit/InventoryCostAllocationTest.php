<?php

declare(strict_types=1);

use App\Modules\Inventory\Domain\Service\CostAllocator;
use App\Shared\Domain\ValueObject\Money;

/*
 * Freight allocation.
 *
 * One property matters more than any individual figure: the allocations must
 * sum to exactly what was handed in. A dong lost here is a dong the shelf is
 * worth less than the shop paid, every single receipt, with nothing in the
 * ledger to explain it.
 */

it('splits a shared cost in proportion to the lines', function (): void {
    $allocated = CostAllocator::allocate(Money::vnd(30_000), [100_000, 200_000]);

    expect($allocated)->toBe([10_000, 20_000]);
});

it('never loses a dong to rounding', function (): void {
    // 10.000 / 3 does not divide. Allocated independently and rounded, the
    // three shares would sum to 9.999.
    $allocated = CostAllocator::allocate(Money::vnd(10_000), [100, 100, 100]);

    expect(array_sum($allocated))->toBe(10_000)
        ->and($allocated)->toBe([3_334, 3_333, 3_333]);
});

it('gives the odd dong to the line that came closest to earning it', function (): void {
    $allocated = CostAllocator::allocate(Money::vnd(1_000), [10, 10, 1_000_000]);

    expect(array_sum($allocated))->toBe(1_000)
        ->and($allocated[2])->toBeGreaterThan($allocated[0]);
});

it('never allocates a line more than its own weight', function (): void {
    /*
     * The property that lets the same method subtract a discount.
     *
     * A hundred one-dong lines and a 99-dong discount floors to nothing
     * everywhere, leaving 99 dong of remainder. Handed to a single line, it
     * would take 99 dong off a line worth one - a negative cost on the
     * shelf. Spread a dong at a time, no line loses more than it is worth.
     */
    $weights = array_fill(0, 100, 1);
    $allocated = CostAllocator::allocate(Money::vnd(99), $weights);

    expect(array_sum($allocated))->toBe(99);

    foreach ($allocated as $index => $share) {
        expect($share)->toBeLessThanOrEqual($weights[$index]);
    }
});

it('keeps every share within its weight across awkward shapes', function (): void {
    foreach ([[1, 1, 1], [1, 2, 3, 4, 5, 6, 7], [999_999, 1], [5], [3, 3, 4]] as $weights) {
        $sum = array_sum($weights);

        // Any amount up to the whole: the range a discount is allowed.
        foreach ([1, intdiv($sum, 3), $sum - 1, $sum] as $amount) {
            $allocated = CostAllocator::allocate(Money::vnd($amount), $weights);

            expect(array_sum($allocated))->toBe($amount);

            foreach ($allocated as $index => $share) {
                expect($share)->toBeLessThanOrEqual($weights[$index]);
            }
        }
    }
});

it('stays exact when the product would overflow a 64-bit integer', function (): void {
    // Ten billion dong spread over ten-billion-dong lines: the product is
    // 10^20, past 2^63, so float arithmetic here would quietly round.
    $allocated = CostAllocator::allocate(Money::vnd(10_000_000_000), [
        10_000_000_000, 10_000_000_000, 10_000_000_001,
    ]);

    expect(array_sum($allocated))->toBe(10_000_000_000);
});

it('keeps the total exact across many awkward splits', function (): void {
    // A property check rather than a single case: whatever the shape, the
    // parts equal the whole.
    foreach ([1, 7, 999, 10_000, 123_457] as $total) {
        foreach ([[1, 1, 1], [1, 2, 3, 4, 5, 6, 7], [999_999, 1], [5]] as $weights) {
            $allocated = CostAllocator::allocate(Money::vnd($total), $weights);

            expect(array_sum($allocated))->toBe($total)
                ->and($allocated)->toHaveCount(count($weights));
        }
    }
});

it('spreads evenly when every line weighs nothing', function (): void {
    // A consignment of free samples that still cost money to deliver.
    $allocated = CostAllocator::allocate(Money::vnd(1_000), [0, 0, 0]);

    expect(array_sum($allocated))->toBe(1_000)
        ->and($allocated)->toBe([334, 333, 333]);
});

it('allocates nothing when there is nothing to allocate', function (): void {
    expect(CostAllocator::allocate(Money::vnd(0), [100, 200]))->toBe([0, 0])
        ->and(CostAllocator::allocate(Money::vnd(5_000), []))->toBe([]);
});
