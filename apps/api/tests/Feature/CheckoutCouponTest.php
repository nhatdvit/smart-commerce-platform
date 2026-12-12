<?php

declare(strict_types=1);

use App\Modules\Identity\Infrastructure\Persistence\Model\User;
use App\Modules\Order\Infrastructure\Persistence\Model\Order;
use App\Modules\Pricing\Infrastructure\Persistence\Model\Coupon;
use App\Modules\Pricing\Infrastructure\Persistence\Model\CouponRedemption;
use App\Modules\Store\Infrastructure\Persistence\Model\Store;
use Database\Seeders\RolePermissionSeeder;

/*
 * A discount code at checkout. `readyStore()`, `checkoutPayload()` and
 * `idempotencyKey()` live in CheckoutTest.php. The basket is 2 x 30.000d.
 */

function storeCoupon(string $storeId, array $overrides = []): Coupon
{
    return Coupon::query()->create(array_merge([
        'store_id' => $storeId,
        'code' => 'SANG10',
        'discount_type' => 'PERCENTAGE',
        'discount_value' => 10,
        'min_order_amount' => 0,
        'redeemed_count' => 0,
        'status' => 'ACTIVE',
        'currency' => 'VND',
    ], $overrides));
}

function quotePayload(string $itemId, string $code = 'SANG10'): array
{
    return ['coupon_code' => $code, 'items' => [['menu_item_id' => $itemId, 'quantity' => 2]]];
}

it('quotes a code without using it up', function (): void {
    [$storeId, $itemId] = readyStore();
    $coupon = storeCoupon($storeId);

    $this->withHeaders(CHECKOUT_HEADERS)
        ->postJson('/api/v1/orders/quote', quotePayload($itemId, 'sang10'))
        ->assertOk()
        ->assertJsonPath('coupon.code', 'SANG10')
        ->assertJsonPath('totals.subtotal.amount', '60000')
        ->assertJsonPath('totals.discount.amount', '6000')
        ->assertJsonPath('totals.total.amount', '54000');

    expect($coupon->refresh()->redeemed_count)->toBe(0)
        ->and(CouponRedemption::query()->count())->toBe(0);
});

it('refuses a code that does not apply, and says why', function (array $overrides, string $message): void {
    [$storeId, $itemId] = readyStore();
    storeCoupon($storeId, $overrides);

    $this->withHeaders(CHECKOUT_HEADERS)
        ->postJson('/api/v1/orders/quote', quotePayload($itemId))
        ->assertStatus(422)
        ->assertJsonPath('code', 'COUPON_NOT_APPLICABLE')
        ->assertJsonPath('details.0.message', $message);
})->with([
    'paused' => [['status' => 'PAUSED'], 'Mã giảm giá không tồn tại hoặc đã ngừng áp dụng.'],
    'expired' => [['ends_at' => '2020-01-01T00:00:00Z'], 'Mã đã hết hạn.'],
    'not started' => [['starts_at' => '2099-01-01T00:00:00Z'], 'Mã chưa tới ngày áp dụng.'],
    'used up' => [['usage_limit' => 1, 'redeemed_count' => 1], 'Mã đã hết lượt sử dụng.'],
    'below minimum' => [['min_order_amount' => 100_000], 'Đơn tối thiểu 100.000đ mới dùng được mã này.'],
]);

it("never applies another store's code", function (): void {
    [, $itemId] = readyStore();
    storeCoupon(Store::factory()->create()->id);

    $this->withHeaders(CHECKOUT_HEADERS)
        ->postJson('/api/v1/orders/quote', quotePayload($itemId))
        ->assertStatus(422)
        ->assertJsonPath('code', 'COUPON_NOT_APPLICABLE');
});

it('holds a percentage to its ceiling and a fixed amount to the subtotal', function (): void {
    [$storeId, $itemId] = readyStore();
    storeCoupon($storeId, ['code' => 'CAPPED', 'discount_value' => 50, 'max_discount_amount' => 7_000]);
    storeCoupon($storeId, ['code' => 'BIG', 'discount_type' => 'FIXED_AMOUNT', 'discount_value' => 90_000]);

    $this->withHeaders(CHECKOUT_HEADERS)
        ->postJson('/api/v1/orders/quote', quotePayload($itemId, 'CAPPED'))
        ->assertJsonPath('totals.discount.amount', '7000');

    $this->withHeaders(CHECKOUT_HEADERS)
        ->postJson('/api/v1/orders/quote', quotePayload($itemId, 'BIG'))
        ->assertJsonPath('totals.discount.amount', '60000')
        ->assertJsonPath('totals.total.amount', '0');
});

it('charges the discounted total, snapshots it and counts the use', function (): void {
    [$storeId, $itemId] = readyStore();
    $coupon = storeCoupon($storeId);

    $this->withHeaders(CHECKOUT_HEADERS)
        ->withHeader('Idempotency-Key', $key = idempotencyKey())
        ->postJson('/api/v1/orders', checkoutPayload($itemId, [
            'coupon_code' => 'sang10',
            'expected_total_amount' => '54000',
        ]))
        ->assertCreated()
        ->assertJsonPath('order.totals.discount.amount', '6000')
        ->assertJsonPath('order.totals.total.amount', '54000')
        ->assertJsonPath('payment.payment.amount.amount', '54000');

    // A retried submit is the same order and the same single use.
    $this->withHeaders(CHECKOUT_HEADERS)
        ->withHeader('Idempotency-Key', $key)
        ->postJson('/api/v1/orders', checkoutPayload($itemId, [
            'coupon_code' => 'sang10',
            'expected_total_amount' => '54000',
        ]))
        ->assertCreated();

    expect($coupon->refresh()->redeemed_count)->toBe(1)
        ->and(CouponRedemption::query()->sole()->discount_amount)->toBe(6_000)
        ->and(Order::query()->count())->toBe(1);
});

it('places nothing when the code is used up or the shown total is stale', function (): void {
    [$storeId, $itemId] = readyStore();
    $coupon = storeCoupon($storeId, ['usage_limit' => 1, 'redeemed_count' => 1]);

    $this->withHeaders(CHECKOUT_HEADERS)
        ->withHeader('Idempotency-Key', idempotencyKey())
        ->postJson('/api/v1/orders', checkoutPayload($itemId, ['coupon_code' => 'SANG10']))
        ->assertStatus(422)
        ->assertJsonPath('code', 'COUPON_NOT_APPLICABLE');

    $coupon->forceFill(['redeemed_count' => 0])->save();

    $this->withHeaders(CHECKOUT_HEADERS)
        ->withHeader('Idempotency-Key', idempotencyKey())
        ->postJson('/api/v1/orders', checkoutPayload($itemId, [
            'coupon_code' => 'SANG10',
            'expected_total_amount' => '60000',
        ]))
        ->assertStatus(409)
        ->assertJsonPath('code', 'PRICE_CHANGED');

    expect(Order::query()->count())->toBe(0)
        ->and($coupon->refresh()->redeemed_count)->toBe(0);
});

it('gives the use back when the customer cancels', function (): void {
    [$storeId, $itemId] = readyStore();
    $coupon = storeCoupon($storeId, ['usage_limit' => 1]);
    $customer = User::factory()->phoneOnly()->create();

    $orderId = $this->actingAs($customer, 'web')
        ->withHeaders(CHECKOUT_HEADERS)
        ->withHeader('Idempotency-Key', idempotencyKey())
        ->postJson('/api/v1/orders', checkoutPayload($itemId, ['coupon_code' => 'SANG10']))
        ->assertCreated()
        ->json('order.id');

    expect($coupon->refresh()->redeemed_count)->toBe(1);

    $this->actingAs($customer, 'web')
        ->withHeaders(CHECKOUT_HEADERS)
        ->postJson("/api/v1/orders/{$orderId}/cancel", [])
        ->assertOk();

    expect($coupon->refresh()->redeemed_count)->toBe(0)
        ->and(CouponRedemption::query()->sole()->released_at)->not->toBeNull();
});

it('gives the use back once when staff cancel', function (): void {
    $this->seed(RolePermissionSeeder::class);

    [$store, $manager] = storeWithStaff();
    $itemId = activeMenuWithItem($store->id)->id;
    enableCash($store->id);
    $coupon = storeCoupon($store->id, ['usage_limit' => 1]);

    $orderId = $this->withHeaders(CHECKOUT_HEADERS)
        ->withHeader('Idempotency-Key', idempotencyKey())
        ->postJson('/api/v1/orders', checkoutPayload($itemId, ['coupon_code' => 'SANG10']))
        ->assertCreated()
        ->json('order.id');

    foreach ([1, 2] as $attempt) {
        $this->actingAs($manager, 'sanctum')
            ->postJson("/api/v1/admin/orders/{$orderId}/status", ['to_status' => 'CANCELLED', 'reason' => 'Hết món'])
            ->assertStatus($attempt === 1 ? 200 : 409);
    }

    expect($coupon->refresh()->redeemed_count)->toBe(0);
});
