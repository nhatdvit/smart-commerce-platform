<?php

declare(strict_types=1);

use App\Modules\Menu\Domain\Enum\MenuStatus;
use App\Modules\Menu\Infrastructure\Persistence\Model\Menu;
use App\Modules\Menu\Infrastructure\Persistence\Model\MenuItem;
use App\Modules\Order\Infrastructure\Persistence\Model\Order;
use App\Modules\Store\Infrastructure\Persistence\Model\Store;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;

/*
 * Dishes sold to order: configuring them, showing them, and ordering them.
 *
 * The shop sells two different things from one menu - what is on the tray this
 * morning, and what is made for the order with notice (chả ốc, two days). This
 * covers the three places that distinction has to hold: the admin write that
 * configures it, the public menu that shows it, and checkout, which is the only
 * one that can refuse a day the kitchen cannot meet.
 *
 * `menuItemFor()` lives in PublicMenuTest.php, `storeWithStaff()` and
 * `menuPayload()` in AdminProductTest.php / AdminMenuTest.php, and the checkout
 * helpers in CheckoutTest.php; Pest loads every file in the suite, so helpers
 * are shared rather than duplicated.
 */

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
});

/** An ACTIVE menu holding one dish made to order, with `$leadDays` of notice. */
function preorderMenuItem(string $storeId, int $leadDays = 2, int $price = 250_000): MenuItem
{
    $menu = Menu::query()->create([
        'store_id' => $storeId,
        'name' => 'Thực đơn hằng ngày',
        'name_key' => 'thuc-don-hang-ngay',
        'status' => MenuStatus::Active->value,
    ]);

    $item = menuItemFor($storeId, $menu->id, 'Chả đặc sản', 'Chả ốc', $price);
    $item->update(['sale_mode' => 'PREORDER', 'preorder_lead_days' => $leadDays]);

    return $item->refresh();
}

/** The store's own today, which is what every notice is counted from. */
function storeToday(Store $store): CarbonImmutable
{
    return CarbonImmutable::now($store->timezone)->startOfDay();
}

it('shows how a dish is sold on the public menu', function (): void {
    $store = Store::factory()->create(['timezone' => 'Asia/Ho_Chi_Minh']);
    config(['commerce.default_store_slug' => $store->slug]);
    $preorder = preorderMenuItem($store->id, 2);
    $tray = menuItemFor($store->id, $preorder->menu_id, 'Bánh mì', 'Bánh mì pate trứng', 20_000, 1);
    $tray->update(['available_quantity' => 40, 'daily_capacity' => 40]);

    $response = $this->getJson('/api/v1/menus/today')->assertOk();

    $items = collect($response->json('items'))->keyBy('id');

    expect($items[$preorder->id]['sale_mode'])->toBe('PREORDER')
        ->and($items[$preorder->id]['preorder_lead_days'])->toBe(2)
        // A dish made to order has no tray, so it reports no portions at all -
        // which is what keeps the storefront from reading it as sold out.
        ->and($items[$preorder->id]['available_quantity'])->toBeNull()
        ->and($items[$tray->id]['sale_mode'])->toBe('TODAY')
        ->and($items[$tray->id]['preorder_lead_days'])->toBeNull()
        ->and($items[$tray->id]['available_quantity'])->toBe(40);
});

it('configures a dish as made to order, clearing today portions', function (): void {
    [$store, $manager] = storeWithStaff();
    $menu = Menu::factory()->inStore($store->id)->create();
    [, $variant] = listableVariant($store->id, 'Chả tôm', 70_000);

    $this->actingAs($manager, 'sanctum')
        ->putJson("/api/v1/admin/menus/{$menu->id}", menuPayload($menu, [[
            'variant_id' => $variant->id,
            'selling_price_amount' => '70000',
            'sale_mode' => 'PREORDER',
            'preorder_lead_days' => 2,
            // Sent and ignored on purpose: a dish made to order has no tray,
            // and the counts are dropped rather than silently stored.
            'available_quantity' => 12,
            'daily_capacity' => 30,
        ]]))
        ->assertOk()
        ->assertJsonPath('items.0.sale_mode', 'PREORDER')
        ->assertJsonPath('items.0.preorder_lead_days', 2)
        ->assertJsonPath('items.0.available_quantity', null)
        ->assertJsonPath('items.0.daily_capacity', null);
});

it('keeps a dish made to order when a later save says nothing about it', function (): void {
    [$store, $manager] = storeWithStaff();
    $menu = Menu::factory()->inStore($store->id)->create();
    [, $variant] = listableVariant($store->id, 'Chả ốc', 250_000);

    $this->actingAs($manager, 'sanctum')
        ->putJson("/api/v1/admin/menus/{$menu->id}", menuPayload($menu, [[
            'variant_id' => $variant->id,
            'selling_price_amount' => '250000',
            'sale_mode' => 'PREORDER',
            'preorder_lead_days' => 3,
        ]]))
        ->assertOk();

    // A client that has never heard of preorders saves a new price. The dish
    // must not quietly become a tray item.
    $this->actingAs($manager, 'sanctum')
        ->putJson("/api/v1/admin/menus/{$menu->id}", menuPayload($menu, [[
            'variant_id' => $variant->id,
            'selling_price_amount' => '260000',
        ]]))
        ->assertOk()
        ->assertJsonPath('items.0.price.amount', '260000')
        ->assertJsonPath('items.0.sale_mode', 'PREORDER')
        ->assertJsonPath('items.0.preorder_lead_days', 3);
});

it('refuses a dish made to order with no notice', function (): void {
    [$store, $manager] = storeWithStaff();
    $menu = Menu::factory()->inStore($store->id)->create();
    [, $variant] = listableVariant($store->id, 'Chả mực', 80_000);

    $this->actingAs($manager, 'sanctum')
        ->putJson("/api/v1/admin/menus/{$menu->id}", menuPayload($menu, [[
            'variant_id' => $variant->id,
            'selling_price_amount' => '80000',
            'sale_mode' => 'PREORDER',
        ]]))
        ->assertStatus(422)
        ->assertJsonPath('code', 'VALIDATION_FAILED');
});

it('refuses an order for a preordered dish with no collection date', function (): void {
    $store = Store::factory()->create(['timezone' => 'Asia/Ho_Chi_Minh']);
    config(['commerce.default_store_slug' => $store->slug]);
    enableCash($store->id);
    $item = preorderMenuItem($store->id, 2);

    $this->withHeaders(CHECKOUT_HEADERS)
        ->postJson('/api/v1/orders', checkoutPayload($item->id), [
            'Idempotency-Key' => idempotencyKey(),
        ])
        ->assertStatus(422)
        ->assertJsonPath('code', 'VALIDATION_FAILED')
        ->assertJsonPath('details.0.field', 'collection_date');

    expect(Order::query()->count())->toBe(0);
});

it('refuses a collection date sooner than the notice the dish needs', function (): void {
    $store = Store::factory()->create(['timezone' => 'Asia/Ho_Chi_Minh']);
    config(['commerce.default_store_slug' => $store->slug]);
    enableCash($store->id);
    $item = preorderMenuItem($store->id, 2);

    $this->withHeaders(CHECKOUT_HEADERS)
        ->postJson('/api/v1/orders', checkoutPayload($item->id, [
            // Tomorrow, for a dish that takes two days.
            'collection_date' => storeToday($store)->addDay()->toDateString(),
        ]), ['Idempotency-Key' => idempotencyKey()])
        ->assertStatus(422)
        ->assertJsonPath('code', 'VALIDATION_FAILED')
        ->assertJsonPath('details.0.field', 'collection_date');

    expect(Order::query()->count())->toBe(0);
});

it('accepts an order for a preordered dish on the earliest day it can be made', function (): void {
    $store = Store::factory()->create(['timezone' => 'Asia/Ho_Chi_Minh']);
    config(['commerce.default_store_slug' => $store->slug]);
    enableCash($store->id);
    $item = preorderMenuItem($store->id, 2);
    $collection = storeToday($store)->addDays(2);

    $this->withHeaders(CHECKOUT_HEADERS)
        ->postJson('/api/v1/orders', checkoutPayload($item->id, [
            'collection_date' => $collection->toDateString(),
        ]), ['Idempotency-Key' => idempotencyKey()])
        ->assertCreated();

    $order = Order::query()->sole();

    // Stored as the store's own midnight on the chosen day, written in UTC as
    // the column requires: the shop's opening hours decide the hour, not
    // checkout, and the stored instant is 17:00 the day before in Hồ Chí Minh.
    expect($order->scheduled_at)->not->toBeNull()
        ->and(CarbonImmutable::parse($order->scheduled_at)->utc()->toDateTimeString())
        ->toBe($collection->utc()->toDateTimeString())
        ->and(CarbonImmutable::parse($order->scheduled_at)->setTimezone($store->timezone)->toTimeString())
        ->toBe('00:00:00')
        // Nothing came off today's tray: there is no tray for this dish.
        ->and($order->items()->sole()->portions_taken)->toBe(0);
});

it('stores the collection day in UTC for a store west of Greenwich', function (): void {
    /*
     * The case that catches a Carbon written without converting: at UTC-5,
     * midnight on the 9th is 05:00 UTC on the 9th. Stored as the wall clock it
     * would read back as the 8th at 19:00 - a day early, and the kitchen would
     * be asked for a dish it has not made.
     */
    $store = Store::factory()->inTimezone('America/New_York')->create();
    config(['commerce.default_store_slug' => $store->slug]);
    enableCash($store->id);
    $item = preorderMenuItem($store->id, 2);
    $collection = storeToday($store)->addDays(2);

    $this->withHeaders(CHECKOUT_HEADERS)
        ->postJson('/api/v1/orders', checkoutPayload($item->id, [
            'collection_date' => $collection->toDateString(),
        ]), ['Idempotency-Key' => idempotencyKey()])
        ->assertCreated();

    $stored = CarbonImmutable::parse(Order::query()->sole()->scheduled_at);

    expect($stored->setTimezone($store->timezone)->toDateString())->toBe($collection->toDateString())
        ->and($stored->setTimezone($store->timezone)->toTimeString())->toBe('00:00:00');
});

it('refuses a basket that mixes a preordered dish with today food', function (): void {
    $store = Store::factory()->create(['timezone' => 'Asia/Ho_Chi_Minh']);
    config(['commerce.default_store_slug' => $store->slug]);
    enableCash($store->id);
    $preorder = preorderMenuItem($store->id, 2);
    $tray = menuItemFor($store->id, $preorder->menu_id, 'Bánh mì', 'Bánh mì pate trứng', 20_000, 1);
    $tray->update(['available_quantity' => 40, 'daily_capacity' => 40]);

    $this->withHeaders(CHECKOUT_HEADERS)
        ->postJson('/api/v1/orders', checkoutPayload($preorder->id, [
            'collection_date' => storeToday($store)->addDays(2)->toDateString(),
            'items' => [
                ['menu_item_id' => $preorder->id, 'quantity' => 1],
                ['menu_item_id' => $tray->id, 'quantity' => 2],
            ],
        ]), ['Idempotency-Key' => idempotencyKey()])
        ->assertStatus(422)
        ->assertJsonPath('code', 'VALIDATION_FAILED')
        ->assertJsonPath('details.0.field', 'items');

    expect(Order::query()->count())->toBe(0);
});
