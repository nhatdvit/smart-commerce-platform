<?php

declare(strict_types=1);

use App\Modules\Identity\Domain\Enum\MembershipStatus;
use App\Modules\Identity\Infrastructure\Persistence\Model\Role;
use App\Modules\Identity\Infrastructure\Persistence\Model\StoreMember;
use App\Modules\Identity\Infrastructure\Persistence\Model\User;
use App\Modules\Inventory\Infrastructure\Persistence\Model\Ingredient;
use App\Modules\Inventory\Infrastructure\Persistence\Model\InventoryBalance;
use App\Modules\Inventory\Infrastructure\Persistence\Model\Unit;
use App\Modules\Store\Infrastructure\Persistence\Model\Store;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UnitSeeder;

/*
 * The inventory API, end to end, through HTTP.
 *
 * The ledger's own tests prove the arithmetic. These prove the arithmetic is
 * reachable, store-scoped and gated: that a delivery typed in by a manager
 * becomes stock with the right cost, and that the kitchen can see the shelf
 * but not what it cost.
 */

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(UnitSeeder::class);
});

function gramId(): string
{
    return Unit::query()->where('code', 'g')->sole()->id;
}

function kiloId(): string
{
    return Unit::query()->where('code', 'kg')->sole()->id;
}

/**
 * A second staff member on a store that already exists.
 *
 * The shared `storeWithStaff` helper creates a NEW store each call and
 * repoints `commerce.default_store_slug` at it, which is right for its own
 * tests and wrong here: comparing what a manager and a kitchen account see of
 * the SAME shelf needs both on one store, with the resolved store unchanged.
 */
function inventoryStaff(Store $store, string $roleCode): User
{
    $user = User::factory()->create();

    StoreMember::query()->create([
        'store_id' => $store->id,
        'user_id' => $user->id,
        'role_id' => Role::query()->where('code', $roleCode)->sole()->id,
        'status' => MembershipStatus::Active->value,
    ]);

    return $user;
}

/** A store nobody in this test is a member of, for cross-store checks. */
function foreignStore(): Store
{
    // Deliberately NOT storeWithStaff: that would repoint the default store
    // slug and the request under test would resolve to the wrong store.
    return Store::factory()->create();
}

function anIngredientRow(string $storeId, string $code = 'THIT-GA'): Ingredient
{
    return Ingredient::query()->create([
        'store_id' => $storeId,
        'code' => $code,
        'name' => 'Thịt gà '.$code,
        'name_key' => mb_strtolower('Thịt gà '.$code),
        'type' => 'RAW',
        'base_unit_id' => gramId(),
        'status' => 'ACTIVE',
    ]);
}

// ----------------------------------------------------------------- reading

it('lists the units every ingredient form needs', function (): void {
    [, $manager] = storeWithStaff();

    $this->actingAs($manager, 'sanctum')
        ->getJson('/api/v1/admin/units')
        ->assertOk()
        // Decimal strings, not JSON numbers: a float here is the one thing
        // the NUMERIC columns exist to avoid.
        ->assertJsonPath('items.0.factor_to_base', '1.000000');
});

it('creates an ingredient and reads it back', function (): void {
    [, $manager] = storeWithStaff();

    $this->actingAs($manager, 'sanctum')
        ->postJson('/api/v1/admin/ingredients', [
            'code' => 'thit-ga',
            'name' => '  Thịt   gà  ',
            'type' => 'RAW',
            'base_unit_id' => gramId(),
            'min_stock' => '500',
            'status' => 'ACTIVE',
        ])
        ->assertCreated()
        // Normalised by the domain, not by the client.
        ->assertJsonPath('code', 'THIT-GA')
        ->assertJsonPath('name', 'Thịt gà')
        ->assertJsonPath('min_stock', '500.0000');

    $this->actingAs($manager, 'sanctum')
        ->getJson('/api/v1/admin/ingredients')
        ->assertOk()
        ->assertJsonPath('items.0.code', 'THIT-GA');
});

it('refuses a second ingredient with the same name', function (): void {
    [$store, $manager] = storeWithStaff();
    anIngredientRow($store->id);

    $this->actingAs($manager, 'sanctum')
        ->postJson('/api/v1/admin/ingredients', [
            'code' => 'OTHER',
            'name' => 'Thịt gà THIT-GA',
            'type' => 'RAW',
            'base_unit_id' => gramId(),
            'status' => 'ACTIVE',
        ])
        ->assertStatus(422)
        ->assertJsonPath('code', 'VALIDATION_FAILED');
});

it('keeps the shelf out of the ingredient form', function (): void {
    [, $manager] = storeWithStaff();

    // A balance with no movement behind it is the one thing the ledger
    // cannot repair, so the field is prohibited rather than ignored.
    $this->actingAs($manager, 'sanctum')
        ->postJson('/api/v1/admin/ingredients', [
            'code' => 'X1', 'name' => 'X', 'type' => 'RAW',
            'base_unit_id' => gramId(), 'status' => 'ACTIVE',
            'quantity' => '100',
        ])
        ->assertStatus(422);
});

// ------------------------------------------------------- receiving goods

it('turns a posted receipt into stock at the right cost', function (): void {
    [$store, $manager] = storeWithStaff();
    $ingredient = anIngredientRow($store->id);

    // Bought in kilos; stocked in grams. The conversion is the point.
    $receipt = $this->actingAs($manager, 'sanctum')
        ->postJson('/api/v1/admin/purchase-receipts', [
            'shipping_amount' => 20_000,
            'items' => [[
                'ingredient_id' => $ingredient->id,
                'quantity' => '5',
                'unit_id' => kiloId(),
                'unit_price' => '100000',
            ]],
        ])
        ->assertCreated()
        ->assertJsonPath('status', 'DRAFT')
        // Subtotal is computed from the lines, never accepted from a client.
        ->assertJsonPath('subtotal_amount.amount', '500000')
        ->assertJsonPath('total_amount.amount', '520000')
        // Resolved only at posting time, so a later change to a conversion
        // cannot rewrite what this delivery cost.
        ->assertJsonPath('items.0.base_quantity', null)
        ->json();

    // Nothing has moved yet.
    expect(InventoryBalance::query()->count())->toBe(0);

    $this->actingAs($manager, 'sanctum')
        ->withHeader('Idempotency-Key', 'receipt-post-0001')
        ->postJson("/api/v1/admin/purchase-receipts/{$receipt['id']}/post")
        ->assertOk()
        ->assertJsonPath('status', 'POSTED')
        ->assertJsonPath('items.0.base_quantity', '5000.0000')
        // Freight lands on the line, because that is what the stock cost.
        ->assertJsonPath('items.0.landed_cost_amount.amount', '520000');

    $balance = InventoryBalance::query()->sole();

    expect((float) $balance->quantity)->toBe(5000.0)
        ->and($balance->value_amount)->toBe(520_000)
        // 520.000d over 5000 g, carried to six places.
        ->and((float) $balance->average_unit_cost)->toBe(104.0);
});

it('refuses to post the same receipt twice', function (): void {
    [$store, $manager] = storeWithStaff();
    $ingredient = anIngredientRow($store->id);

    $receipt = $this->actingAs($manager, 'sanctum')
        ->postJson('/api/v1/admin/purchase-receipts', [
            'items' => [[
                'ingredient_id' => $ingredient->id,
                'quantity' => '1000', 'unit_id' => gramId(), 'unit_price' => '100',
            ]],
        ])->json();

    $post = fn (string $key) => $this->actingAs($manager, 'sanctum')
        ->withHeader('Idempotency-Key', $key)
        ->postJson("/api/v1/admin/purchase-receipts/{$receipt['id']}/post");

    $post('first-try')->assertOk();

    // A different key is a genuinely new request, and the state machine -
    // not the idempotency cache - is what stops the stock being counted
    // twice.
    $post('second-try')->assertStatus(409)
        ->assertJsonPath('code', 'INVALID_STATE_TRANSITION');

    expect((float) InventoryBalance::query()->sole()->quantity)->toBe(1000.0);
});

it('refuses a receipt line whose units cannot be bridged', function (): void {
    [$store, $manager] = storeWithStaff();
    $ingredient = anIngredientRow($store->id);
    $piece = Unit::query()->where('code', 'cai')->sole();

    $receipt = $this->actingAs($manager, 'sanctum')
        ->postJson('/api/v1/admin/purchase-receipts', [
            'items' => [[
                'ingredient_id' => $ingredient->id,
                'quantity' => '3', 'unit_id' => $piece->id, 'unit_price' => '1000',
            ]],
        ])->json();

    // How many grams is "one piece"? Nothing universal answers that, and a
    // guess would mis-cost every dish using this ingredient.
    $this->actingAs($manager, 'sanctum')
        ->withHeader('Idempotency-Key', 'bad-units')
        ->postJson("/api/v1/admin/purchase-receipts/{$receipt['id']}/post")
        ->assertStatus(422);

    expect(InventoryBalance::query()->count())->toBe(0);
});

it('refuses a receipt line from another store', function (): void {
    [, $manager] = storeWithStaff();
    $theirs = anIngredientRow(foreignStore()->id, 'THEIRS');

    $this->actingAs($manager, 'sanctum')
        ->postJson('/api/v1/admin/purchase-receipts', [
            'items' => [[
                'ingredient_id' => $theirs->id,
                'quantity' => '1', 'unit_id' => gramId(), 'unit_price' => '1',
            ]],
        ])
        ->assertStatus(422);
});

// ----------------------------------------------------------------- access

it('shows the kitchen the shelf but not what it cost', function (): void {
    [$store, $manager] = storeWithStaff();
    $kitchen = inventoryStaff($store, 'KITCHEN_STAFF');
    $ingredient = anIngredientRow($store->id);

    $receipt = $this->actingAs($manager, 'sanctum')
        ->postJson('/api/v1/admin/purchase-receipts', [
            'items' => [[
                'ingredient_id' => $ingredient->id,
                'quantity' => '1000', 'unit_id' => gramId(), 'unit_price' => '100',
            ]],
        ])->json();

    $this->actingAs($manager, 'sanctum')
        ->withHeader('Idempotency-Key', 'kitchen-view-1')
        ->postJson("/api/v1/admin/purchase-receipts/{$receipt['id']}/post")
        ->assertOk();

    // The manager sees the money.
    $this->actingAs($manager, 'sanctum')
        ->getJson('/api/v1/admin/stock/balances')
        ->assertOk()
        ->assertJsonPath('items.0.quantity', '1000.0000')
        ->assertJsonPath('items.0.value_amount', '100000');

    // The kitchen sees the shelf, and the money keys are ABSENT rather than
    // null: a null would say "there is a figure here you may not have".
    $kitchenView = $this->actingAs($kitchen, 'sanctum')
        ->getJson('/api/v1/admin/stock/balances')
        ->assertOk()
        ->assertJsonPath('items.0.quantity', '1000.0000')
        ->json();

    expect($kitchenView['items'][0])->not->toHaveKey('value_amount')
        ->and($kitchenView['items'][0])->not->toHaveKey('average_unit_cost');
});

it('keeps goods receipts away from the kitchen entirely', function (): void {
    [$store] = storeWithStaff();
    $kitchen = inventoryStaff($store, 'KITCHEN_STAFF');

    // A receipt is money the shop spent, so reading one needs cost access.
    $this->actingAs($kitchen, 'sanctum')
        ->getJson('/api/v1/admin/purchase-receipts')
        ->assertForbidden()
        ->assertJsonPath('code', 'STORE_SCOPE_DENIED');
});

it('refuses a cashier, who has no inventory grant at all', function (): void {
    [$store] = storeWithStaff();
    $cashier = inventoryStaff($store, 'CASHIER');

    $this->actingAs($cashier, 'sanctum')
        ->getJson('/api/v1/admin/ingredients')
        ->assertForbidden();

    $this->actingAs($cashier, 'sanctum')
        ->postJson('/api/v1/admin/ingredients', [
            'code' => 'X1', 'name' => 'X', 'type' => 'RAW',
            'base_unit_id' => gramId(), 'status' => 'ACTIVE',
        ])
        ->assertForbidden();
});

it('lets the kitchen read ingredients but not change them', function (): void {
    [$store] = storeWithStaff();
    $kitchen = inventoryStaff($store, 'KITCHEN_STAFF');
    anIngredientRow($store->id);

    $this->actingAs($kitchen, 'sanctum')
        ->getJson('/api/v1/admin/ingredients')
        ->assertOk();

    $this->actingAs($kitchen, 'sanctum')
        ->postJson('/api/v1/admin/ingredients', [
            'code' => 'X1', 'name' => 'X', 'type' => 'RAW',
            'base_unit_id' => gramId(), 'status' => 'ACTIVE',
        ])
        ->assertForbidden();
});

it('reports another store ingredient as missing', function (): void {
    [, $manager] = storeWithStaff();
    $theirs = anIngredientRow(foreignStore()->id, 'THEIRS');

    // Not "forbidden": confirming the id exists elsewhere would be an
    // enumeration oracle.
    $this->actingAs($manager, 'sanctum')
        ->putJson("/api/v1/admin/ingredients/{$theirs->id}", [
            'code' => 'THEIRS', 'name' => 'Nope', 'type' => 'RAW',
            'base_unit_id' => gramId(), 'status' => 'ACTIVE',
        ])
        ->assertNotFound()
        ->assertJsonPath('code', 'RESOURCE_NOT_FOUND');
});

it('refuses an unauthenticated caller', function (): void {
    $this->getJson('/api/v1/admin/ingredients')->assertUnauthorized();
});

it('records the ledger entry behind a posted receipt', function (): void {
    [$store, $manager] = storeWithStaff();
    $ingredient = anIngredientRow($store->id);

    $receipt = $this->actingAs($manager, 'sanctum')
        ->postJson('/api/v1/admin/purchase-receipts', [
            'items' => [[
                'ingredient_id' => $ingredient->id,
                'quantity' => '2', 'unit_id' => kiloId(), 'unit_price' => '50000',
            ]],
        ])->json();

    $this->actingAs($manager, 'sanctum')
        ->withHeader('Idempotency-Key', 'ledger-1')
        ->postJson("/api/v1/admin/purchase-receipts/{$receipt['id']}/post")
        ->assertOk();

    $this->actingAs($manager, 'sanctum')
        ->getJson('/api/v1/admin/stock/movements')
        ->assertOk()
        ->assertJsonPath('items.0.type', 'PURCHASE_IN')
        ->assertJsonPath('items.0.quantity', '2000.0000')
        ->assertJsonPath('items.0.balance_after', '2000.0000')
        // Every movement names the document that caused it.
        ->assertJsonPath('items.0.reference_type', 'purchase_receipt')
        ->assertJsonPath('items.0.reference_id', $receipt['id'])
        // And who posted it, joined from users - a column name that only the
        // database can confirm, which is why it is asserted here rather than
        // trusted to read correctly.
        ->assertJsonPath('items.0.actor_name', $manager->full_name);
});

// --------------------------------------------------------- shared amounts

it('puts exactly what the shop paid onto the shelf', function (): void {
    /*
     * The invariant that ties the two halves of a receipt together.
     *
     * Freight is added to the cost of the goods and a discount is taken off
     * it, both spread across the lines in proportion. So the landed costs -
     * the figures the weighted average is computed from - must sum to the
     * receipt total, which is what left the till. Any other sum means the
     * shelf is worth more or less than the shop paid, for good, with nothing
     * in the ledger to explain the gap.
     */
    [$store, $manager] = storeWithStaff();
    $chicken = anIngredientRow($store->id, 'THIT-GA');
    $bread = anIngredientRow($store->id, 'BANH-MI');

    $receipt = $this->actingAs($manager, 'sanctum')
        ->postJson('/api/v1/admin/purchase-receipts', [
            'discount_amount' => 20_000,
            'shipping_amount' => 15_000,
            'items' => [
                [
                    'ingredient_id' => $chicken->id,
                    'quantity' => '2', 'unit_id' => kiloId(), 'unit_price' => '100000',
                ],
                [
                    'ingredient_id' => $bread->id,
                    'quantity' => '1', 'unit_id' => kiloId(), 'unit_price' => '100000',
                ],
            ],
        ])->assertCreated()->json();

    // 300.000 goods - 20.000 discount + 15.000 freight.
    expect($receipt['total_amount']['amount'])->toBe('295000');

    $posted = $this->actingAs($manager, 'sanctum')
        ->withHeader('Idempotency-Key', 'discount-1')
        ->postJson("/api/v1/admin/purchase-receipts/{$receipt['id']}/post")
        ->assertOk()
        ->json();

    $landed = array_sum(array_map(
        static fn (array $line): int => (int) $line['landed_cost_amount']['amount'],
        $posted['items'],
    ));

    expect($landed)->toBe(295_000);

    // And the shelf agrees: two thirds of the receipt went to the chicken.
    $balances = $this->actingAs($manager, 'sanctum')
        ->getJson('/api/v1/admin/stock/balances')
        ->assertOk()
        ->json('items');

    $value = array_sum(array_map(
        static fn (array $row): int => (int) $row['value_amount'],
        $balances,
    ));

    expect($value)->toBe(295_000);
});

it('refuses a discount larger than the goods it applies to', function (): void {
    // A 422 naming the field, not a 500 from the table's CHECK on
    // total_amount - and stricter than that CHECK, because posting spreads
    // the discount over the lines.
    [$store, $manager] = storeWithStaff();
    $ingredient = anIngredientRow($store->id);

    $this->actingAs($manager, 'sanctum')
        ->postJson('/api/v1/admin/purchase-receipts', [
            'discount_amount' => 150_000,
            'items' => [[
                'ingredient_id' => $ingredient->id,
                'quantity' => '1', 'unit_id' => kiloId(), 'unit_price' => '100000',
            ]],
        ])
        ->assertStatus(422)
        ->assertJsonPath('code', 'VALIDATION_FAILED')
        ->assertJsonPath('details.0.field', 'discount_amount');
});

it('allows a discount that takes the receipt to nothing', function (): void {
    // The boundary: goods given free but invoiced, which a shop does record.
    [$store, $manager] = storeWithStaff();
    $ingredient = anIngredientRow($store->id);

    $receipt = $this->actingAs($manager, 'sanctum')
        ->postJson('/api/v1/admin/purchase-receipts', [
            'discount_amount' => 100_000,
            'items' => [[
                'ingredient_id' => $ingredient->id,
                'quantity' => '1', 'unit_id' => kiloId(), 'unit_price' => '100000',
            ]],
        ])->assertCreated()->json();

    expect($receipt['total_amount']['amount'])->toBe('0');

    $posted = $this->actingAs($manager, 'sanctum')
        ->withHeader('Idempotency-Key', 'discount-free')
        ->postJson("/api/v1/admin/purchase-receipts/{$receipt['id']}/post")
        ->assertOk()
        ->json();

    expect($posted['items'][0]['landed_cost_amount']['amount'])->toBe('0');
});
