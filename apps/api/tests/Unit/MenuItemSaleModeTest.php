<?php

declare(strict_types=1);

use App\Modules\Menu\Domain\Entity\MenuItem;
use App\Modules\Menu\Domain\Enum\SaleMode;
use App\Shared\Domain\Exception\BusinessRuleViolation;
use App\Shared\Domain\ValueObject\Money;
use App\Shared\Presentation\Http\ErrorCode;

/*
 * How a dish is sold, as the domain enforces it.
 *
 * The pairing of mode and notice, and the fact that a dish made to order has
 * no portions, are invariants rather than conventions: the database holds the
 * same two rules as CHECK constraints, and these are what make sure no caller
 * ever reaches them.
 */

const SALE_MODE_VARIANT = '01930000-0000-7000-8000-0000000000aa';

function trayItem(?int $left = 10, ?int $capacity = 10): MenuItem
{
    return MenuItem::create(null, SALE_MODE_VARIANT, Money::vnd(30_000), true, $left, $capacity);
}

function preorderItem(?int $leadDays = 2, ?int $left = null, ?int $capacity = null): MenuItem
{
    return MenuItem::create(
        null,
        SALE_MODE_VARIANT,
        Money::vnd(250_000),
        true,
        $left,
        $capacity,
        0,
        SaleMode::Preorder,
        $leadDays,
    );
}

it('sells off today tray by default, with no notice', function (): void {
    $item = trayItem();

    expect($item->saleMode)->toBe(SaleMode::Today)
        ->and($item->preorderLeadDays)->toBeNull()
        ->and($item->noticeDays())->toBe(0)
        ->and($item->isCounted())->toBeTrue();
});

it('drops a notice given for a dish sold off the tray', function (): void {
    $item = MenuItem::create(
        null,
        SALE_MODE_VARIANT,
        Money::vnd(30_000),
        true,
        10,
        10,
        0,
        SaleMode::Today,
        3,
    );

    expect($item->preorderLeadDays)->toBeNull()
        ->and($item->noticeDays())->toBe(0);
});

it('keeps the notice a preordered dish needs', function (): void {
    $item = preorderItem(2);

    expect($item->saleMode)->toBe(SaleMode::Preorder)
        ->and($item->preorderLeadDays)->toBe(2)
        ->and($item->noticeDays())->toBe(2);
});

it('counts no portions for a preordered dish, whatever it is given', function (): void {
    // A dish made for the order does not come off this morning's tray, so the
    // counts are dropped rather than stored - the same rule the database holds.
    $item = preorderItem(2, 40, 40);

    expect($item->availableQuantity)->toBeNull()
        ->and($item->dailyCapacity)->toBeNull()
        ->and($item->isCounted())->toBeFalse();
});

it('takes nothing off a preordered dish when it is ordered', function (): void {
    $item = preorderItem(2);

    expect($item->withPortionsTaken(3))->toBe($item);
});

it('refuses a preordered dish with no notice', function (): void {
    $attempt = static fn (): MenuItem => preorderItem(null);

    expect($attempt)->toThrow(function (BusinessRuleViolation $e): void {
        expect($e->errorCode)->toBe(ErrorCode::ValidationFailed)
            ->and(json_encode($e->details, JSON_UNESCAPED_UNICODE))->toContain('preorder_lead_days');
    });
});

it('refuses a notice of zero days or longer than a month', function (int $leadDays): void {
    expect(static fn (): MenuItem => preorderItem($leadDays))->toThrow(BusinessRuleViolation::class);
})->with([0, -1, MenuItem::MAX_PREORDER_LEAD_DAYS + 1]);

it('keeps the mode and notice through an availability change', function (): void {
    $paused = preorderItem(2)->withAvailability(false, null, null);

    expect($paused->isAvailable)->toBeFalse()
        ->and($paused->saleMode)->toBe(SaleMode::Preorder)
        ->and($paused->preorderLeadDays)->toBe(2);
});
