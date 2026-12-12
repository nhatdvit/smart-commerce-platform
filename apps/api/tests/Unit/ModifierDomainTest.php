<?php

declare(strict_types=1);

use App\Modules\Catalog\Application\DTO\ModifierGroupSnapshot;
use App\Modules\Catalog\Application\DTO\ModifierOptionSnapshot;
use App\Modules\Catalog\Domain\Entity\ModifierGroup;
use App\Modules\Catalog\Domain\Entity\ModifierOption;
use App\Modules\Catalog\Domain\Enum\CatalogStatus;
use App\Shared\Domain\Exception\BusinessRuleViolation;
use App\Shared\Domain\ValueObject\Money;
use App\Shared\Presentation\Http\ErrorCode;

/*
 * Modifier rules, with no database and no framework.
 *
 * Two different rules live in two different places, and these tests keep
 * them apart on purpose:
 *
 *   ModifierGroup          is the group CONFIGURED sanely? Checked when an
 *                          admin saves it, and it has to hold for a seeder
 *                          or an import too.
 *   ModifierGroupSnapshot  does a BASKET answer it? Checked at checkout, in
 *                          the Order module, against Catalog's exported read
 *                          model rather than its tables.
 *
 * Neither is the other restated, which is why both exist (CLAUDE.md sections
 * 3 and 12).
 */

function anOption(
    string $id,
    string $name = 'Thêm trứng',
    int $priceDelta = 5_000,
    bool $selectable = true,
): ModifierOptionSnapshot {
    return new ModifierOptionSnapshot($id, $name, Money::vnd($priceDelta), $selectable, 0);
}

function aGroupSnapshot(
    int $minSelect = 0,
    ?int $maxSelect = null,
    ?array $options = null,
): ModifierGroupSnapshot {
    return new ModifierGroupSnapshot(
        'group-1',
        'Topping',
        null,
        $minSelect,
        $maxSelect,
        $options ?? [anOption('opt-1'), anOption('opt-2', 'Thêm pate', 3_000)],
        0,
    );
}

function domainOption(string $name = 'Thêm trứng', int $priceDelta = 5_000): ModifierOption
{
    return ModifierOption::create(null, $name, Money::vnd($priceDelta));
}

// ----------------------------------------------------------- configuration

it('reads "bắt buộc" off the minimum rather than a flag of its own', function (): void {
    $optional = ModifierGroup::create(
        null, 'store-1', 'Topping', null, 0, 3, CatalogStatus::Active, 0, [domainOption()],
    );
    $required = ModifierGroup::create(
        null, 'store-1', 'Nhân bánh', null, 1, 1, CatalogStatus::Active, 0, [domainOption('Pate')],
    );

    expect($optional->isRequired())->toBeFalse()
        ->and($required->isRequired())->toBeTrue()
        // One answer only is a radio group; anything else is checkboxes.
        ->and($required->allowsMultiple())->toBeFalse()
        ->and($optional->allowsMultiple())->toBeTrue();
});

it('refuses a group with no options at all', function (): void {
    expect(fn (): ModifierGroup => ModifierGroup::create(
        null, 'store-1', 'Topping', null, 0, null, CatalogStatus::Active, 0, [],
    ))->toThrow(BusinessRuleViolation::class);
});

it('refuses a group that requires more choices than it offers', function (): void {
    // Three required from two options can never be satisfied, so the dish
    // could never be ordered. Caught here rather than by a customer.
    expect(fn (): ModifierGroup => ModifierGroup::create(
        null, 'store-1', 'Topping', null, 3, 3, CatalogStatus::Active, 0,
        [domainOption('Thêm trứng'), domainOption('Thêm pate', 3_000)],
    ))->toThrow(BusinessRuleViolation::class);
});

it('refuses a maximum below the minimum', function (): void {
    expect(fn (): ModifierGroup => ModifierGroup::create(
        null, 'store-1', 'Topping', null, 2, 1, CatalogStatus::Active, 0,
        [domainOption('A'), domainOption('B'), domainOption('C')],
    ))->toThrow(BusinessRuleViolation::class);
});

it('refuses a group allowing no selections at all', function (): void {
    expect(fn (): ModifierGroup => ModifierGroup::create(
        null, 'store-1', 'Topping', null, 0, 0, CatalogStatus::Active, 0, [domainOption()],
    ))->toThrow(BusinessRuleViolation::class);
});

it('refuses two options of the same name, whatever the case', function (): void {
    expect(fn (): ModifierGroup => ModifierGroup::create(
        null, 'store-1', 'Topping', null, 0, null, CatalogStatus::Active, 0,
        [domainOption('Thêm trứng'), domainOption('THÊM TRỨNG')],
    ))->toThrow(BusinessRuleViolation::class);
});

it('refuses a negative price delta', function (): void {
    // A negative modifier is not a discount, it is a mistake that would flow
    // straight into an order total.
    expect(fn (): ModifierOption => ModifierOption::create(null, 'Bớt đá', Money::vnd(-2_000)))
        ->toThrow(BusinessRuleViolation::class);
});

it('treats an option as selectable only when it is both listable and in stock', function (): void {
    $soldOut = ModifierOption::create(null, 'Thêm trứng', Money::vnd(5_000), false);
    $retired = ModifierOption::create(
        null, 'Thêm pate', Money::vnd(3_000), true, CatalogStatus::Archived,
    );

    expect($soldOut->isSelectable())->toBeFalse()
        ->and($retired->isSelectable())->toBeFalse()
        ->and(domainOption()->isSelectable())->toBeTrue();
});

// -------------------------------------------------------- answering a group

it('accepts a selection inside the allowed range', function (): void {
    $group = aGroupSnapshot(minSelect: 1, maxSelect: 2);

    $group->assertSelection(['opt-1'], 'items.0.modifier_option_ids');
    $group->assertSelection(['opt-1', 'opt-2'], 'items.0.modifier_option_ids');
})->throwsNoExceptions();

it('refuses a required group that was not answered', function (): void {
    $group = aGroupSnapshot(minSelect: 1, maxSelect: 1);

    expect(fn () => $group->assertSelection([], 'items.0.modifier_option_ids'))
        ->toThrow(BusinessRuleViolation::class);
});

it('refuses more selections than the group allows', function (): void {
    $group = aGroupSnapshot(minSelect: 0, maxSelect: 1);

    expect(fn () => $group->assertSelection(['opt-1', 'opt-2'], 'items.0.modifier_option_ids'))
        ->toThrow(BusinessRuleViolation::class);
});

it('allows any number when the group sets no ceiling', function (): void {
    $group = aGroupSnapshot(minSelect: 0, maxSelect: null);

    $group->assertSelection(['opt-1', 'opt-2'], 'items.0.modifier_option_ids');
})->throwsNoExceptions();

it('refuses an option the kitchen has run out of, rather than dropping it', function (): void {
    $group = aGroupSnapshot(options: [anOption('opt-1', selectable: false)]);

    // OUT_OF_STOCK, not VALIDATION_FAILED: the customer asked for something
    // real that is simply gone, and quietly giving them none would be found
    // out at the counter.
    try {
        $group->assertSelection(['opt-1'], 'items.0.modifier_option_ids');
        $this->fail('Expected the sold-out option to be refused');
    } catch (BusinessRuleViolation $violation) {
        expect($violation->errorCode)->toBe(ErrorCode::OutOfStock);
    }
});

it('prices only the options that were chosen', function (): void {
    $group = aGroupSnapshot();

    expect($group->priceOf(['opt-1'])->amount)->toBe(5_000)
        ->and($group->priceOf(['opt-1', 'opt-2'])->amount)->toBe(8_000)
        ->and($group->priceOf([])->amount)->toBe(0);
});
