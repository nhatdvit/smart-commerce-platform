<?php

declare(strict_types=1);

use App\Modules\Identity\Infrastructure\Persistence\Model\User;
use App\Modules\Menu\Infrastructure\Persistence\Model\MenuItem;
use App\Modules\Order\Infrastructure\Persistence\Model\Order;
use App\Modules\Order\Infrastructure\Persistence\Model\OrderItem;
use App\Modules\Payment\Domain\Enum\PaymentMethod;
use App\Modules\Payment\Infrastructure\Persistence\Model\PaymentMethodSetting;
use App\Modules\Store\Infrastructure\Persistence\Model\Store;
use Database\Seeders\RolePermissionSeeder;

/*
 * Today's portions: an order takes them off the count, a cancelled or expired
 * order gives them back. `readyStore()`, `activeMenuWithItem()`,
 * `checkoutPayload()` and `idempotencyKey()` live in CheckoutTest.php;
 * `menuItemFor()` in PublicMenuTest.php; `storeWithStaff()` in
 * AdminProductTest.php.
 */

/** A menu item that is counted: `$left` of `$capacity` portions remain today. */
function countItem(MenuItem $item, int $left, int $capacity = 20): MenuItem
{
    $item->forceFill([
        'available_quantity' => $left,
        'daily_capacity' => $capacity,
        'is_available' => $left > 0,
    ])->save();

    return $item;
}

function placeOrder(mixed $test, string $itemId, int $quantity, array $overrides = []): Illuminate\Testing\TestResponse
{
    return $test->withHeaders(CHECKOUT_HEADERS)
        ->withHeader('Idempotency-Key', idempotencyKey())
        ->postJson('/api/v1/orders', checkoutPayload($itemId, array_merge([
            'items' => [['menu_item_id' => $itemId, 'quantity' => $quantity]],
        ], $overrides)));
}

it('takes the ordered portions off the count and records them on the line', function (): void {
    [, $itemId] = readyStore();
    $item = countItem(MenuItem::query()->findOrFail($itemId), 20);

    $orderId = placeOrder($this, $itemId, 3)->assertCreated()->json('order.id');

    $item->refresh();
    $line = OrderItem::query()->where('order_id', $orderId)->sole();

    expect($item->available_quantity)->toBe(17)
        ->and($item->daily_capacity)->toBe(20)
        ->and($item->is_available)->toBeTrue()
        ->and($line->menu_item_id)->toBe($itemId)
        ->and($line->portions_taken)->toBe(3);
});

it('does not count an item that is not counted', function (): void {
    [, $itemId] = readyStore();

    $orderId = placeOrder($this, $itemId, 5)->assertCreated()->json('order.id');

    $item = MenuItem::query()->findOrFail($itemId);
    $line = OrderItem::query()->where('order_id', $orderId)->sole();

    expect($item->available_quantity)->toBeNull()
        ->and($item->is_available)->toBeTrue()
        ->and($line->menu_item_id)->toBe($itemId)
        ->and($line->portions_taken)->toBe(0);
});

it('marks the dish sold out when the last portions go, and refuses the next customer', function (): void {
    [, $itemId] = readyStore();
    $item = countItem(MenuItem::query()->findOrFail($itemId), 2);

    placeOrder($this, $itemId, 2)->assertCreated();

    expect($item->refresh()->available_quantity)->toBe(0)
        ->and($item->is_available)->toBeFalse();

    placeOrder($this, $itemId, 1)
        ->assertStatus(409)
        ->assertJsonPath('code', 'OUT_OF_STOCK');

    expect(Order::query()->count())->toBe(1)
        ->and($item->refresh()->available_quantity)->toBe(0);
});

it('refuses more than is left, names the dish, and takes nothing', function (): void {
    [, $itemId] = readyStore();
    $item = countItem(MenuItem::query()->findOrFail($itemId), 2);

    $response = placeOrder($this, $itemId, 3)
        ->assertStatus(409)
        ->assertJsonPath('code', 'OUT_OF_STOCK');

    expect(json_encode($response->json(), JSON_UNESCAPED_UNICODE))->toContain('chỉ còn 2 suất')
        ->and(Order::query()->count())->toBe(0)
        ->and($item->refresh()->available_quantity)->toBe(2);
});

it('adds up the same dish across lines before checking what is left', function (): void {
    [, $itemId] = readyStore();
    $item = countItem(MenuItem::query()->findOrFail($itemId), 4);

    $split = [
        'items' => [
            ['menu_item_id' => $itemId, 'quantity' => 3],
            ['menu_item_id' => $itemId, 'quantity' => 3],
        ],
    ];

    placeOrder($this, $itemId, 0, $split)
        ->assertStatus(409)
        ->assertJsonPath('code', 'OUT_OF_STOCK');

    expect($item->refresh()->available_quantity)->toBe(4);

    $fits = ['items' => [
        ['menu_item_id' => $itemId, 'quantity' => 2],
        ['menu_item_id' => $itemId, 'quantity' => 2],
    ]];

    $orderId = placeOrder($this, $itemId, 0, $fits)->assertCreated()->json('order.id');

    expect($item->refresh()->available_quantity)->toBe(0)
        ->and(OrderItem::query()->where('order_id', $orderId)->sum('portions_taken'))->toEqual(4);
});

it('quotes an order that asks for more than is left as out of stock', function (): void {
    [$storeId, $itemId] = readyStore();
    countItem(MenuItem::query()->findOrFail($itemId), 1);
    storeCoupon($storeId);

    $this->withHeaders(CHECKOUT_HEADERS)
        ->postJson('/api/v1/orders/quote', quotePayload($itemId))
        ->assertStatus(409)
        ->assertJsonPath('code', 'OUT_OF_STOCK');
});

it('takes nothing when the order itself cannot be placed', function (): void {
    $store = Store::factory()->create();
    config(['commerce.default_store_slug' => $store->slug]);
    // Bank transfer is switched on but the store has no account to pay into, so
    // checkout fails late - after the portions would already have been taken.
    // (A configuration fault, answered 400 INVALID_STORE_CONTEXT, not a 422.)
    PaymentMethodSetting::query()->create([
        'store_id' => $store->id,
        'method' => PaymentMethod::BankTransfer->value,
        'enabled' => true,
    ]);
    $item = countItem(activeMenuWithItem($store->id), 10);

    placeOrder($this, $item->id, 2, ['payment_method' => 'BANK_TRANSFER'])
        ->assertStatus(400)
        ->assertJsonPath('code', 'INVALID_STORE_CONTEXT');

    expect(Order::query()->count())->toBe(0)
        ->and($item->refresh()->available_quantity)->toBe(10);
});

it('gives the portions back when the customer cancels, and puts a sold-out dish back on sale', function (): void {
    [, $itemId] = readyStore();
    $item = countItem(MenuItem::query()->findOrFail($itemId), 2);
    $customer = User::factory()->phoneOnly()->create();

    $orderId = $this->actingAs($customer, 'web')
        ->withHeaders(CHECKOUT_HEADERS)
        ->withHeader('Idempotency-Key', idempotencyKey())
        ->postJson('/api/v1/orders', checkoutPayload($itemId))
        ->assertCreated()
        ->json('order.id');

    expect($item->refresh()->available_quantity)->toBe(0)
        ->and($item->is_available)->toBeFalse();

    $this->actingAs($customer, 'web')
        ->withHeaders(CHECKOUT_HEADERS)
        ->postJson("/api/v1/orders/{$orderId}/cancel", [])
        ->assertOk();

    expect($item->refresh()->available_quantity)->toBe(2)
        ->and($item->is_available)->toBeTrue()
        ->and(OrderItem::query()->where('order_id', $orderId)->sole()->portions_taken)->toBe(0);
});

it('gives the portions back once when staff cancel, however often the request repeats', function (): void {
    $this->seed(RolePermissionSeeder::class);

    [$store, $manager] = storeWithStaff();
    enableCash($store->id);
    $item = countItem(activeMenuWithItem($store->id), 20);

    $orderId = placeOrder($this, $item->id, 4)->assertCreated()->json('order.id');
    expect($item->refresh()->available_quantity)->toBe(16);

    foreach ([1, 2] as $attempt) {
        $this->actingAs($manager, 'sanctum')
            ->postJson("/api/v1/admin/orders/{$orderId}/status", ['to_status' => 'CANCELLED', 'reason' => 'Hết món'])
            ->assertStatus($attempt === 1 ? 200 : 409);
    }

    expect($item->refresh()->available_quantity)->toBe(20);
});

it('gives the portions back when an unpaid transfer order expires', function (): void {
    $this->seed(RolePermissionSeeder::class);

    [$store, $manager] = storeWithStaff();
    enableBankTransfer($store->id);
    $item = countItem(activeMenuWithItem($store->id), 20);

    $orderId = placeOrder($this, $item->id, 5, ['payment_method' => 'BANK_TRANSFER'])
        ->assertCreated()
        ->assertJsonPath('order.status', 'PENDING_PAYMENT')
        ->json('order.id');

    expect($item->refresh()->available_quantity)->toBe(15);

    $this->actingAs($manager, 'sanctum')
        ->postJson("/api/v1/admin/orders/{$orderId}/status", ['to_status' => 'EXPIRED'])
        ->assertOk();

    expect($item->refresh()->available_quantity)->toBe(20);
});

it('does not hand back more than was prepared if the kitchen has written a new sheet', function (): void {
    $this->seed(RolePermissionSeeder::class);

    [$store, $manager] = storeWithStaff();
    enableCash($store->id);
    $item = countItem(activeMenuWithItem($store->id), 20);

    $orderId = placeOrder($this, $item->id, 4)->assertCreated()->json('order.id');

    // Next morning's sheet: 20 prepared, 20 left - the order's 4 are not part of it.
    countItem($item, 20);

    $this->actingAs($manager, 'sanctum')
        ->postJson("/api/v1/admin/orders/{$orderId}/status", ['to_status' => 'CANCELLED', 'reason' => 'Khách đổi ý'])
        ->assertOk();

    expect($item->refresh()->available_quantity)->toBe(20);
});

it('leaves the count alone when a cancelled order took nothing', function (): void {
    $this->seed(RolePermissionSeeder::class);

    [$store, $manager] = storeWithStaff();
    enableCash($store->id);
    // Placed while the dish was not counted, counted afterwards.
    $item = activeMenuWithItem($store->id);

    $orderId = placeOrder($this, $item->id, 4)->assertCreated()->json('order.id');
    countItem($item, 7);

    $this->actingAs($manager, 'sanctum')
        ->postJson("/api/v1/admin/orders/{$orderId}/status", ['to_status' => 'CANCELLED', 'reason' => 'Khách đổi ý'])
        ->assertOk();

    expect($item->refresh()->available_quantity)->toBe(7);
});

it('does not return portions for an order that is merely moving through the kitchen', function (): void {
    $this->seed(RolePermissionSeeder::class);

    [$store, $manager] = storeWithStaff();
    enableCash($store->id);
    $item = countItem(activeMenuWithItem($store->id), 20);

    $orderId = placeOrder($this, $item->id, 4)->assertCreated()->json('order.id');

    foreach (['CONFIRMED', 'PREPARING', 'READY', 'COMPLETED'] as $status) {
        $this->actingAs($manager, 'sanctum')
            ->postJson("/api/v1/admin/orders/{$orderId}/status", ['to_status' => $status])
            ->assertOk();
    }

    expect($item->refresh()->available_quantity)->toBe(16);
});
