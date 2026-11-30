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

it('gives the remainder to the largest line', function (): void {
    // The largest line is the one least distorted by absorbing the odd dong.
    $allocated = CostAllocator::allocate(Money::vnd(1_000), [10, 10, 1_000_000]);

    expect(array_sum($allocated))->toBe(1_000)
        ->and($allocated[2])->toBeGreaterThan($allocated[0]);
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
