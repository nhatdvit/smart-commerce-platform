<?php

declare(strict_types=1);

use App\Modules\Pricing\Domain\Enum\CouponStatus;
use App\Modules\Pricing\Infrastructure\Persistence\Model\Coupon;
use App\Modules\Store\Infrastructure\Persistence\Model\Store;

/*
 * The storefront's offers tab: `GET /api/v1/coupons`.
 *
 * Public - no session, no permission - so these tests never call actingAs.
 * What keeps that safe is the default in the data, and most of what is
 * checked here is what must NOT come back: a code nobody published, a code
 * that no longer works, another store's codes, and the counters that say how
 * a shop is trading.
 *
 * Against real MariaDB like every other feature test: `is_public` is a
 * TINYINT(1) with a DEFAULT, and a default is exactly the kind of thing
 * SQLite would hand back differently.
 */

it('lists only codes the operator published', function (): void {
    $store = Store::factory()->create();

    Coupon::factory()->inStore($store->id)->advertised()->code('CONGKHAI')->create();
    // Created the ordinary way: an apology code, a partner's code, a flyer
    // for one street. None of these may be handed to everybody.
    Coupon::factory()->inStore($store->id)->code('RIENGTU')->create();

    config(['commerce.default_store_slug' => $store->slug]);

    $response = $this->getJson('/api/v1/coupons')
        ->assertOk()
        ->assertJsonCount(1, 'items')
        ->assertJsonPath('items.0.code', 'CONGKHAI');

    expect(collect($response->json('items'))->pluck('code'))->not->toContain('RIENGTU');
});

it('keeps a published code that does not work right now out of the list', function (): void {
    $store = Store::factory()->create();

    Coupon::factory()->inStore($store->id)->advertised()->code('CHAYNGAY')->create();
    Coupon::factory()->inStore($store->id)->advertised()->code('HETHAN')->endedYesterday()->create();
    Coupon::factory()->inStore($store->id)->advertised()->code('CHUATOI')->startsTomorrow()->create();
    Coupon::factory()->inStore($store->id)->advertised()->code('HETLUOT')->used(10, 10)->create();
    Coupon::factory()->inStore($store->id)->advertised()->code('TAMDUNG')
        ->status(CouponStatus::Paused)->create();
    Coupon::factory()->inStore($store->id)->advertised()->code('LUUTRU')
        ->status(CouponStatus::Archived)->create();

    config(['commerce.default_store_slug' => $store->slug]);

    $response = $this->getJson('/api/v1/coupons')
        ->assertOk()
        ->assertJsonCount(1, 'items')
        ->assertJsonPath('items.0.code', 'CHAYNGAY');

    expect(collect($response->json('items'))->pluck('code'))
        ->not->toContain('HETHAN', 'CHUATOI', 'HETLUOT', 'TAMDUNG', 'LUUTRU');
});

it('never shows another store published codes', function (): void {
    $store = Store::factory()->create();
    $other = Store::factory()->create();

    Coupon::factory()->inStore($store->id)->advertised()->code('CUAHANGA')->create();
    Coupon::factory()->inStore($other->id)->advertised()->code('CUAHANGB')->create();

    config(['commerce.default_store_slug' => $store->slug]);

    $this->getJson('/api/v1/coupons')
        ->assertOk()
        ->assertJsonCount(1, 'items')
        ->assertJsonPath('items.0.code', 'CUAHANGA');
});

it('tells a customer what the code does without what the shop keeps to itself', function (): void {
    $store = Store::factory()->create();

    Coupon::factory()->inStore($store->id)
        ->advertised()
        ->code('SANG10')
        ->percentage(10, 20_000)
        ->used(7, 100)
        ->create([
            'description' => 'Giảm 10% cho đơn sáng',
            'min_order_amount' => 100_000,
            'ends_at' => now()->addDays(7)->toImmutable(),
        ]);

    config(['commerce.default_store_slug' => $store->slug]);

    $response = $this->getJson('/api/v1/coupons')
        ->assertOk()
        ->assertJsonPath('items.0.code', 'SANG10')
        ->assertJsonPath('items.0.description', 'Giảm 10% cho đơn sáng')
        ->assertJsonPath('items.0.discount_type', 'PERCENTAGE')
        ->assertJsonPath('items.0.discount_value', 10)
        ->assertJsonPath('items.0.max_discount_amount.amount', '20000')
        ->assertJsonPath('items.0.min_order_amount.amount', '100000');

    // How much of a campaign is left, and the key the code is stored under,
    // are the shop's business - see PublicCouponResource.
    $item = $response->json('items.0');
    expect($item)->toHaveKey('ends_at')
        ->and($item)->not->toHaveKeys([
            'id',
            'store_id',
            'usage_limit',
            'redeemed_count',
            'remaining_uses',
            'status',
            'availability',
        ]);
});

it('answers a store with nothing to advertise with an empty list', function (): void {
    $store = Store::factory()->create();
    Coupon::factory()->inStore($store->id)->create();

    config(['commerce.default_store_slug' => $store->slug]);

    $this->getJson('/api/v1/coupons')
        ->assertOk()
        ->assertJsonCount(0, 'items');
});
