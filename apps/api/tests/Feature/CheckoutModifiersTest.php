<?php

declare(strict_types=1);

use App\Modules\Catalog\Infrastructure\Persistence\Model\ModifierGroup;
use App\Modules\Catalog\Infrastructure\Persistence\Model\ModifierOption;
use App\Modules\Catalog\Infrastructure\Persistence\Model\ProductModifierGroup;
use App\Modules\Catalog\Infrastructure\Persistence\Model\ProductVariant;
use App\Modules\Menu\Infrastructure\Persistence\Model\MenuItem;
use App\Modules\Order\Application\Contract\ProvidesSalesTotals;
use App\Modules\Order\Infrastructure\Persistence\Model\Order;
use App\Modules\Order\Infrastructure\Persistence\Model\OrderItem;
use App\Modules\Order\Infrastructure\Persistence\Model\OrderItemModifier;
use App\Modules\Store\Infrastructure\Persistence\Model\Store;

/*
 * Toppings through checkout, against real MariaDB.
 *
 * The rule under test throughout is CLAUDE.md section 6: the server prices
 * the basket. The client sends option IDS and nothing else, so there is no
 * payload in these tests that could make a topping cheaper than the shop
 * configured it - and the ones that try are refused.
 *
 * `readyStore()`, `activeMenuWithItem()`, `checkoutPayload()`,
 * `idempotencyKey()` and `CHECKOUT_HEADERS` live in CheckoutTest.php; Pest
 * loads every file in the suite, so helpers are shared.
 */

/**
 * A modifier group attached to the product behind a menu item.
 *
 * @param  list<array{name: string, price: int, available?: bool, cost?: int|null}>  $options
 */
function attachModifierGroup(
    string $storeId,
    string $menuItemId,
    string $name = 'Topping',
    int $minSelect = 0,
    ?int $maxSelect = 2,
    array $options = [],
): ModifierGroup {
    $group = ModifierGroup::factory()
        ->inStore($storeId)
        ->selecting($minSelect, $maxSelect)
        ->create(['name' => $name]);

    foreach ($options === [] ? [['name' => 'Thêm trứng', 'price' => 5_000]] : $options as $index => $option) {
        ModifierOption::factory()
            ->forGroup($group->id, $storeId)
            ->create([
                'name' => $option['name'],
                'price_delta_amount' => $option['price'],
                'is_available' => $option['available'] ?? true,
                'cost_price_amount' => $option['cost'] ?? null,
                'sort_order' => $index,
            ]);
    }

    $variantId = MenuItem::query()->whereKey($menuItemId)->sole()->product_variant_id;
    $productId = ProductVariant::query()->whereKey($variantId)->sole()->product_id;

    ProductModifierGroup::query()->create([
        'store_id' => $storeId,
        'product_id' => $productId,
        'modifier_group_id' => $group->id,
        'sort_order' => 0,
    ]);

    return $group->refresh()->load('options');
}

function optionIdNamed(ModifierGroup $group, string $name): string
{
    return $group->options->firstWhere('name', $name)->id;
}

it('shows a dish modifier groups on the public menu', function (): void {
    [$storeId, $menuItemId] = readyStore();
    attachModifierGroup($storeId, $menuItemId, minSelect: 1, maxSelect: 1, options: [
        ['name' => 'Thêm trứng', 'price' => 5_000],
        ['name' => 'Thêm pate', 'price' => 3_000, 'available' => false],
    ]);

    $this->getJson('/api/v1/menus/today')
        ->assertOk()
        ->assertJsonPath('items.0.modifier_groups.0.name', 'Topping')
        ->assertJsonPath('items.0.modifier_groups.0.min_select', 1)
        ->assertJsonPath('items.0.modifier_groups.0.max_select', 1)
        ->assertJsonPath('items.0.modifier_groups.0.required', true)
        ->assertJsonPath('items.0.modifier_groups.0.options.0.name', 'Thêm trứng')
        ->assertJsonPath('items.0.modifier_groups.0.options.0.price_delta.amount', '5000')
        // Run out, but still listed: the storefront greys it rather than
        // pretending it never existed.
        ->assertJsonPath('items.0.modifier_groups.0.options.1.is_available', false);
});

it('leaves an archived option off the menu entirely', function (): void {
    [$storeId, $menuItemId] = readyStore();
    $group = attachModifierGroup($storeId, $menuItemId, options: [
        ['name' => 'Thêm trứng', 'price' => 5_000],
        ['name' => 'Thêm pate', 'price' => 3_000],
    ]);

    ModifierOption::query()
        ->whereKey(optionIdNamed($group, 'Thêm pate'))
        ->update(['status' => 'ARCHIVED']);

    // Retired is not "sold out": it is gone, and nothing should show it.
    $this->getJson('/api/v1/menus/today')
        ->assertOk()
        ->assertJsonCount(1, 'items.0.modifier_groups.0.options');
});

it('prices a line from the server own figures and snapshots them', function (): void {
    [$storeId, $menuItemId] = readyStore();
    $group = attachModifierGroup($storeId, $menuItemId, options: [
        ['name' => 'Thêm trứng', 'price' => 5_000, 'cost' => 2_000],
        ['name' => 'Thêm pate', 'price' => 3_000, 'cost' => 1_000],
    ]);

    $this->withHeaders(CHECKOUT_HEADERS + ['Idempotency-Key' => idempotencyKey()])
        ->postJson('/api/v1/orders', checkoutPayload($menuItemId, [
            'items' => [[
                'menu_item_id' => $menuItemId,
                'quantity' => 2,
                'modifier_option_ids' => [
                    optionIdNamed($group, 'Thêm trứng'),
                    optionIdNamed($group, 'Thêm pate'),
                ],
            ]],
        ]))
        ->assertCreated();

    $order = Order::query()->sole();
    $item = OrderItem::query()->where('order_id', $order->id)->sole();

    // (30.000 + 5.000 + 3.000) x 2
    expect($item->modifiers_total_amount)->toBe(8_000)
        ->and($item->line_total_amount)->toBe(76_000)
        ->and($order->subtotal_amount)->toBe(76_000)
        ->and($order->total_amount)->toBe(76_000);

    $modifiers = OrderItemModifier::query()
        ->where('order_item_id', $item->id)
        ->orderBy('sort_order')
        ->get();

    // Names and amounts are COPIES. Renaming the topping tomorrow must not
    // rewrite this receipt.
    expect($modifiers)->toHaveCount(2)
        ->and($modifiers[0]->group_name)->toBe('Topping')
        ->and($modifiers[0]->option_name)->toBe('Thêm trứng')
        ->and($modifiers[0]->unit_price_amount)->toBe(5_000)
        ->and($modifiers[0]->unit_cost_amount)->toBe(2_000)
        ->and($modifiers[1]->option_name)->toBe('Thêm pate');
});

it('keeps a renamed topping readable on an order already placed', function (): void {
    [$storeId, $menuItemId] = readyStore();
    $group = attachModifierGroup($storeId, $menuItemId);

    $this->withHeaders(CHECKOUT_HEADERS + ['Idempotency-Key' => idempotencyKey()])
        ->postJson('/api/v1/orders', checkoutPayload($menuItemId, [
            'items' => [[
                'menu_item_id' => $menuItemId,
                'quantity' => 1,
                'modifier_option_ids' => [optionIdNamed($group, 'Thêm trứng')],
            ]],
        ]))
        ->assertCreated();

    ModifierOption::query()
        ->whereKey(optionIdNamed($group, 'Thêm trứng'))
        ->update(['name' => 'Trứng ốp la', 'price_delta_amount' => 9_000]);

    $stored = OrderItemModifier::query()->sole();

    expect($stored->option_name)->toBe('Thêm trứng')
        ->and($stored->unit_price_amount)->toBe(5_000);
});

it('refuses a required group the basket did not answer', function (): void {
    [$storeId, $menuItemId] = readyStore();
    attachModifierGroup($storeId, $menuItemId, 'Nhân bánh', minSelect: 1, maxSelect: 1);

    $this->withHeaders(CHECKOUT_HEADERS + ['Idempotency-Key' => idempotencyKey()])
        ->postJson('/api/v1/orders', checkoutPayload($menuItemId, [
            'items' => [['menu_item_id' => $menuItemId, 'quantity' => 1]],
        ]))
        ->assertStatus(422)
        ->assertJsonPath('code', 'VALIDATION_FAILED');

    expect(Order::query()->count())->toBe(0);
});

it('refuses more selections than the group allows', function (): void {
    [$storeId, $menuItemId] = readyStore();
    $group = attachModifierGroup($storeId, $menuItemId, maxSelect: 1, options: [
        ['name' => 'Thêm trứng', 'price' => 5_000],
        ['name' => 'Thêm pate', 'price' => 3_000],
    ]);

    $this->withHeaders(CHECKOUT_HEADERS + ['Idempotency-Key' => idempotencyKey()])
        ->postJson('/api/v1/orders', checkoutPayload($menuItemId, [
            'items' => [[
                'menu_item_id' => $menuItemId,
                'quantity' => 1,
                'modifier_option_ids' => [
                    optionIdNamed($group, 'Thêm trứng'),
                    optionIdNamed($group, 'Thêm pate'),
                ],
            ]],
        ]))
        ->assertStatus(422);

    expect(Order::query()->count())->toBe(0);
});

it('refuses an option the kitchen has run out of', function (): void {
    [$storeId, $menuItemId] = readyStore();
    $group = attachModifierGroup($storeId, $menuItemId, options: [
        ['name' => 'Thêm trứng', 'price' => 5_000, 'available' => false],
    ]);

    $this->withHeaders(CHECKOUT_HEADERS + ['Idempotency-Key' => idempotencyKey()])
        ->postJson('/api/v1/orders', checkoutPayload($menuItemId, [
            'items' => [[
                'menu_item_id' => $menuItemId,
                'quantity' => 1,
                'modifier_option_ids' => [optionIdNamed($group, 'Thêm trứng')],
            ]],
        ]))
        ->assertStatus(409)
        ->assertJsonPath('code', 'OUT_OF_STOCK');

    expect(Order::query()->count())->toBe(0);
});

it('refuses an option belonging to another dish', function (): void {
    [$storeId, $menuItemId] = readyStore();
    $menuId = MenuItem::query()->whereKey($menuItemId)->sole()->menu_id;
    $other = menuItemFor($storeId, $menuId, 'Bánh mì', 'Bánh mì pate', 20_000);
    $foreignGroup = attachModifierGroup($storeId, $other->id, 'Topping bánh mì');

    // The option exists in this store, is in stock and is priced - but this
    // dish does not offer it. A basket naming another dish's cheap topping
    // must not be priced as if it did.
    $this->withHeaders(CHECKOUT_HEADERS + ['Idempotency-Key' => idempotencyKey()])
        ->postJson('/api/v1/orders', checkoutPayload($menuItemId, [
            'items' => [[
                'menu_item_id' => $menuItemId,
                'quantity' => 1,
                'modifier_option_ids' => [optionIdNamed($foreignGroup, 'Thêm trứng')],
            ]],
        ]))
        ->assertStatus(422);

    expect(Order::query()->count())->toBe(0);
});

it('refuses an option belonging to another store', function (): void {
    [$storeId, $menuItemId] = readyStore();

    $otherStore = Store::factory()->create();
    $otherItem = activeMenuWithItem($otherStore->id, 20_000, 'Xôi lạc');
    $foreign = attachModifierGroup($otherStore->id, $otherItem->id);

    $this->withHeaders(CHECKOUT_HEADERS + ['Idempotency-Key' => idempotencyKey()])
        ->postJson('/api/v1/orders', checkoutPayload($menuItemId, [
            'items' => [[
                'menu_item_id' => $menuItemId,
                'quantity' => 1,
                'modifier_option_ids' => [optionIdNamed($foreign, 'Thêm trứng')],
            ]],
        ]))
        ->assertStatus(422);

    expect(Order::query()->count())->toBe(0);
});

it('charges the same topping once when the client sends it twice', function (): void {
    [$storeId, $menuItemId] = readyStore();
    $group = attachModifierGroup($storeId, $menuItemId);
    $optionId = optionIdNamed($group, 'Thêm trứng');

    // There is no quantity on a modifier, so a repeat can only be a client
    // sending its checkbox state carelessly. Charging twice is the worse
    // reading, and the unique index would refuse the second row anyway.
    $this->withHeaders(CHECKOUT_HEADERS + ['Idempotency-Key' => idempotencyKey()])
        ->postJson('/api/v1/orders', checkoutPayload($menuItemId, [
            'items' => [[
                'menu_item_id' => $menuItemId,
                'quantity' => 1,
                'modifier_option_ids' => [$optionId, $optionId],
            ]],
        ]))
        ->assertCreated();

    $item = OrderItem::query()->sole();

    expect($item->modifiers_total_amount)->toBe(5_000)
        ->and($item->line_total_amount)->toBe(35_000)
        ->and(OrderItemModifier::query()->count())->toBe(1);
});

it('ignores the total the client believed and refuses a stale one', function (): void {
    [$storeId, $menuItemId] = readyStore();
    $group = attachModifierGroup($storeId, $menuItemId);

    // The customer was shown the dish alone, then added a topping without
    // re-quoting. The server prices what is really there and refuses the
    // number nobody agreed to, rather than charging either silently.
    $this->withHeaders(CHECKOUT_HEADERS + ['Idempotency-Key' => idempotencyKey()])
        ->postJson('/api/v1/orders', checkoutPayload($menuItemId, [
            'items' => [[
                'menu_item_id' => $menuItemId,
                'quantity' => 1,
                'modifier_option_ids' => [optionIdNamed($group, 'Thêm trứng')],
            ]],
            'expected_total_amount' => '30000',
        ]))
        ->assertStatus(409)
        ->assertJsonPath('code', 'PRICE_CHANGED');

    expect(Order::query()->count())->toBe(0);
});

it('quotes a basket with its toppings included', function (): void {
    [$storeId, $menuItemId] = readyStore();
    $group = attachModifierGroup($storeId, $menuItemId);

    storeCoupon($storeId);

    // Without the toppings in the quote, the discount would be worked out
    // on a subtotal the customer never had.
    $this->withHeaders(CHECKOUT_HEADERS)
        ->postJson('/api/v1/orders/quote', [
            'coupon_code' => 'SANG10',
            'items' => [[
                'menu_item_id' => $menuItemId,
                'quantity' => 1,
                'modifier_option_ids' => [optionIdNamed($group, 'Thêm trứng')],
            ]],
        ])
        ->assertOk()
        ->assertJsonPath('totals.subtotal.amount', '35000')
        ->assertJsonPath('totals.discount.amount', '3500')
        ->assertJsonPath('totals.total.amount', '31500');
});

it('returns the toppings on the order a customer reads back', function (): void {
    [$storeId, $menuItemId] = readyStore();
    $group = attachModifierGroup($storeId, $menuItemId);

    $created = $this->withHeaders(CHECKOUT_HEADERS + ['Idempotency-Key' => idempotencyKey()])
        ->postJson('/api/v1/orders', checkoutPayload($menuItemId, [
            'items' => [[
                'menu_item_id' => $menuItemId,
                'quantity' => 1,
                'modifier_option_ids' => [optionIdNamed($group, 'Thêm trứng')],
            ]],
        ]))
        ->assertCreated()
        ->json();

    $this->getJson('/api/v1/orders/'.$created['order']['id'], [
        'X-Guest-Order-Token' => $created['guest_order_token'],
    ])
        ->assertOk()
        ->assertJsonPath('items.0.modifiers.0.group_name', 'Topping')
        ->assertJsonPath('items.0.modifiers.0.option_name', 'Thêm trứng')
        ->assertJsonPath('items.0.modifiers.0.unit_price.amount', '5000')
        ->assertJsonPath('items.0.modifiers_total.amount', '5000')
        // Never a cost figure: this response is served to the customer.
        ->assertJsonMissingPath('items.0.modifiers.0.unit_cost');
});

it('never offers a draft group or a draft option to a customer', function (): void {
    [$storeId, $menuItemId] = readyStore();
    $group = attachModifierGroup($storeId, $menuItemId, options: [
        ['name' => 'Thêm trứng', 'price' => 5_000],
        ['name' => 'Thêm pate', 'price' => 3_000],
    ]);
    ModifierOption::query()->whereKey(optionIdNamed($group, 'Thêm pate'))->update(['status' => 'DRAFT']);

    $this->getJson('/api/v1/menus/today')
        ->assertOk()
        ->assertJsonCount(1, 'items.0.modifier_groups.0.options');

    ModifierGroup::query()->whereKey($group->id)->update(['status' => 'DRAFT']);
    app()->forgetScopedInstances();

    $this->getJson('/api/v1/menus/today')
        ->assertOk()
        ->assertJsonCount(0, 'items.0.modifier_groups');
});

it('counts a topping cost in the sales totals, and an unknown one as unknown', function (): void {
    [$storeId, $menuItemId] = readyStore();
    $group = attachModifierGroup($storeId, $menuItemId, options: [
        ['name' => 'Thêm trứng', 'price' => 5_000, 'cost' => 2_000],
        ['name' => 'Thêm pate', 'price' => 3_000],
    ]);
    $variantId = MenuItem::query()->whereKey($menuItemId)->sole()->product_variant_id;
    ProductVariant::query()->whereKey($variantId)->update(['cost_price_amount' => 10_000]);

    foreach (['Thêm trứng', 'Thêm pate'] as $topping) {
        $this->withHeaders(CHECKOUT_HEADERS + ['Idempotency-Key' => idempotencyKey()])
            ->postJson('/api/v1/orders', checkoutPayload($menuItemId, [
                'items' => [[
                    'menu_item_id' => $menuItemId,
                    'quantity' => 2,
                    'modifier_option_ids' => [optionIdNamed($group, $topping)],
                ]],
            ]))
            ->assertCreated();
    }

    $totals = app(ProvidesSalesTotals::class)->forRange(
        $storeId,
        now()->toImmutable()->subDay(),
        now()->toImmutable()->addDay(),
    );

    // The egg line is (10.000 + 2.000) x 2. The pate line has no recorded
    // topping cost, so the whole line is uncosted rather than half-costed.
    expect($totals->costedCogs->amount)->toBe(24_000)
        ->and($totals->costedLineCount)->toBe(1)
        ->and($totals->uncostedLineCount)->toBe(1);
});
