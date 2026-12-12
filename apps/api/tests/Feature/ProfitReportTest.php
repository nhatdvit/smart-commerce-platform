<?php

declare(strict_types=1);

use App\Modules\Catalog\Infrastructure\Persistence\Model\ProductVariant;
use App\Modules\Order\Infrastructure\Persistence\Model\OrderItem;
use App\Modules\Store\Infrastructure\Persistence\Model\Store;
use Database\Seeders\RolePermissionSeeder;

/*
 * Giá vốn, operating expenses and the profit report built from them, through
 * HTTP. Reuses the store, menu and checkout helpers of AdminProductTest and
 * CheckoutTest.
 */

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
});

/** Sells two portions at 30.000đ through the real checkout. */
function sellTwo(string $menuItemId): void
{
    test()->withHeaders(CHECKOUT_HEADERS)->postJson('/api/v1/orders', checkoutPayload($menuItemId), [
        'Idempotency-Key' => idempotencyKey(),
    ])->assertCreated();
}

function setCost(string $variantId, ?int $cost): void
{
    ProductVariant::query()->whereKey($variantId)->update(['cost_price_amount' => $cost]);
}

/** @return array{0: Store, 1: App\Modules\Identity\Infrastructure\Persistence\Model\User, 2: App\Modules\Menu\Infrastructure\Persistence\Model\MenuItem} */
function sellingStore(string $role = 'STORE_MANAGER'): array
{
    [$store, $user] = storeWithStaff($role);
    enableCash($store->id);

    return [$store, $user, activeMenuWithItem($store->id, 30_000)];
}

function profitUrl(): string
{
    return '/api/v1/admin/reports/profit';
}

it('keeps the stored cost when an edit does not mention it, and clears it when told to', function (): void {
    [, $user] = storeWithStaff();

    $payload = productPayload();
    $payload['variants'][0]['cost_price_amount'] = '12000';

    $created = $this->actingAs($user)->postJson('/api/v1/admin/products', $payload)
        ->assertCreated()
        ->assertJsonPath('variants.0.cost_price.amount', '12000')
        ->json();

    $edit = productPayload(['name' => 'Bánh mì đổi tên']);
    $edit['variants'][0]['id'] = $created['variants'][0]['id'];

    $this->putJson('/api/v1/admin/products/'.$created['id'], $edit)
        ->assertOk()
        ->assertJsonPath('variants.0.cost_price.amount', '12000');

    $edit['variants'][0]['cost_price_amount'] = null;

    $this->putJson('/api/v1/admin/products/'.$created['id'], $edit)
        ->assertOk()
        ->assertJsonPath('variants.0.cost_price', null);
});

it('snapshots the cost on the order line, so a later price rise changes nothing', function (): void {
    [, $user, $item] = sellingStore();
    setCost($item->product_variant_id, 12_000);

    sellTwo($item->id);
    setCost($item->product_variant_id, 25_000);

    expect(OrderItem::query()->sole()->unit_cost_amount)->toBe(12_000);

    $this->actingAs($user)->getJson(profitUrl())
        ->assertOk()
        ->assertJsonPath('revenue.amount', '60000')
        ->assertJsonPath('cogs.amount', '24000')
        ->assertJsonPath('gross_profit.amount', '36000')
        ->assertJsonPath('net_profit.amount', '36000')
        ->assertJsonPath('cost_coverage.is_complete', true)
        ->assertJsonPath('is_profitable', true);
});

it('reports a loss once operating expenses outweigh the gross profit', function (): void {
    [$store, $user, $item] = sellingStore();
    setCost($item->product_variant_id, 12_000);
    sellTwo($item->id);

    $this->actingAs($user)->postJson('/api/v1/admin/expenses', [
        'description' => 'Tiền gas',
        'total_amount' => '50000',
        'incurred_on' => now($store->timezone)->format('Y-m-d'),
    ])->assertCreated();

    $this->getJson(profitUrl())
        ->assertOk()
        ->assertJsonPath('expenses.total.amount', '50000')
        ->assertJsonPath('net_profit.amount', '-14000')
        ->assertJsonPath('is_profitable', false);
});

it('never treats an unrecorded cost as zero without saying so', function (): void {
    [, $user, $item] = sellingStore();
    sellTwo($item->id);

    $this->actingAs($user)->getJson(profitUrl())
        ->assertOk()
        ->assertJsonPath('cost_coverage.is_complete', false)
        ->assertJsonPath('cost_coverage.unestimable_line_count', 1)
        ->assertJsonPath('products.0.profit', null);

    setCost($item->product_variant_id, 10_000);

    $this->getJson(profitUrl())
        ->assertOk()
        ->assertJsonPath('cost_coverage.unestimable_line_count', 0)
        ->assertJsonPath('estimate.cogs.amount', '20000')
        ->assertJsonPath('estimate.gross_profit.amount', '40000');
});

it('keeps the report and the expense book away from the counter', function (): void {
    [, $cashier] = storeWithStaff('CASHIER');

    $this->actingAs($cashier)->getJson(profitUrl())->assertForbidden();
    $this->getJson('/api/v1/admin/expenses')->assertForbidden();
});

it('does not let one store edit or delete another store\'s expense', function (): void {
    [$first, $owner] = storeWithStaff();

    $expense = $this->actingAs($owner)->postJson('/api/v1/admin/expenses', [
        'description' => 'Tiền điện',
        'total_amount' => '100000',
        'incurred_on' => now($first->timezone)->format('Y-m-d'),
    ])->assertCreated()->json();

    [, $outsider] = storeWithStaff();

    $this->actingAs($outsider)
        ->deleteJson('/api/v1/admin/expenses/'.$expense['id'])
        ->assertNotFound();
    $this->getJson(profitUrl())->assertOk()->assertJsonPath('expenses.total.amount', '0');
});
