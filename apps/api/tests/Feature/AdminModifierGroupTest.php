<?php

declare(strict_types=1);

use App\Modules\Catalog\Infrastructure\Persistence\Model\ModifierGroup;
use App\Modules\Catalog\Infrastructure\Persistence\Model\ModifierOption;
use App\Modules\Catalog\Infrastructure\Persistence\Model\ProductModifierGroup;
use Database\Seeders\RolePermissionSeeder;

/*
 * Admin modifier-group endpoints, against real MariaDB.
 *
 * SQLite could not run these: the duplicate-name rule is a generated column
 * plus a unique index, cross-store integrity is a composite foreign key, and
 * both behave differently or not at all there (CLAUDE.md section 12).
 *
 * `storeWithStaff()` and `productPayload()` live in AdminProductTest.php;
 * Pest loads every file in the suite, so helpers are shared rather than
 * duplicated.
 */

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
});

/**
 * A valid modifier-group payload, shaped like the admin form's.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function modifierGroupPayload(array $overrides = []): array
{
    return array_replace([
        'name' => 'Topping',
        'status' => 'ACTIVE',
        'help_text' => 'Chọn tối đa 2 món thêm',
        'min_select' => 0,
        'max_select' => 2,
        'options' => [
            ['name' => 'Thêm trứng', 'price_delta_amount' => '5000', 'status' => 'ACTIVE'],
            ['name' => 'Thêm pate', 'price_delta_amount' => '3000', 'status' => 'ACTIVE'],
        ],
    ], $overrides);
}

it('creates a group with its options and derives "required" from the minimum', function (): void {
    [, $manager] = storeWithStaff();

    $this->actingAs($manager, 'sanctum')
        ->postJson('/api/v1/admin/modifier-groups', modifierGroupPayload())
        ->assertCreated()
        ->assertJsonPath('name', 'Topping')
        ->assertJsonPath('min_select', 0)
        ->assertJsonPath('max_select', 2)
        // Derived, never stored: the schema holds one pair of numbers, so a
        // flag and a number can never drift apart.
        ->assertJsonPath('required', false)
        ->assertJsonPath('allows_multiple', true)
        ->assertJsonPath('options.0.name', 'Thêm trứng')
        ->assertJsonPath('options.0.price_delta.amount', '5000')
        ->assertJsonPath('options.0.is_available', true);
});

it('calls a group required when it asks for at least one choice', function (): void {
    [, $manager] = storeWithStaff();

    $this->actingAs($manager, 'sanctum')
        ->postJson('/api/v1/admin/modifier-groups', modifierGroupPayload([
            'name' => 'Nhân bánh',
            'min_select' => 1,
            'max_select' => 1,
        ]))
        ->assertCreated()
        ->assertJsonPath('required', true)
        ->assertJsonPath('allows_multiple', false);
});

it('accepts a group with no ceiling on how many may be chosen', function (): void {
    [, $manager] = storeWithStaff();

    $this->actingAs($manager, 'sanctum')
        ->postJson('/api/v1/admin/modifier-groups', modifierGroupPayload(['max_select' => null]))
        ->assertCreated()
        ->assertJsonPath('max_select', null);
});

it('refuses a group requiring more choices than it offers', function (): void {
    [, $manager] = storeWithStaff();

    $this->actingAs($manager, 'sanctum')
        ->postJson('/api/v1/admin/modifier-groups', modifierGroupPayload([
            'min_select' => 3,
            'max_select' => 3,
        ]))
        ->assertStatus(422);
});

it('refuses a negative price delta', function (): void {
    [, $manager] = storeWithStaff();

    $this->actingAs($manager, 'sanctum')
        ->postJson('/api/v1/admin/modifier-groups', modifierGroupPayload([
            'options' => [['name' => 'Bớt đá', 'price_delta_amount' => '-2000', 'status' => 'ACTIVE']],
        ]))
        ->assertStatus(422);
});

it('refuses a second live group of the same name, whatever the case', function (): void {
    [, $manager] = storeWithStaff();

    $this->actingAs($manager, 'sanctum')
        ->postJson('/api/v1/admin/modifier-groups', modifierGroupPayload())
        ->assertCreated();

    $this->actingAs($manager, 'sanctum')
        ->postJson('/api/v1/admin/modifier-groups', modifierGroupPayload(['name' => 'TOPPING']))
        ->assertStatus(422);
});

it('archives an option that an edit leaves out, rather than deleting it', function (): void {
    [$store, $manager] = storeWithStaff();

    $created = $this->actingAs($manager, 'sanctum')
        ->postJson('/api/v1/admin/modifier-groups', modifierGroupPayload())
        ->json();

    $this->actingAs($manager, 'sanctum')
        ->putJson('/api/v1/admin/modifier-groups/'.$created['id'], modifierGroupPayload([
            'options' => [[
                'id' => $created['options'][0]['id'],
                'name' => 'Thêm trứng',
                'price_delta_amount' => '6000',
                'status' => 'ACTIVE',
            ]],
        ]))
        ->assertOk()
        ->assertJsonPath('options.0.price_delta.amount', '6000');

    // The dropped option is still there, retired: order_item_modifiers
    // points at it with a restricting foreign key, and a receipt that lost
    // what it sold is worse than a row nobody offers.
    $dropped = ModifierOption::query()
        ->where('store_id', $store->id)
        ->where('name', 'Thêm pate')
        ->sole();

    expect($dropped->status->value)->toBe('ARCHIVED');
});

it('keeps a cost the edit did not mention, and clears one sent as null', function (): void {
    [$store, $manager] = storeWithStaff();

    $created = $this->actingAs($manager, 'sanctum')
        ->postJson('/api/v1/admin/modifier-groups', modifierGroupPayload([
            'options' => [[
                'name' => 'Thêm trứng',
                'price_delta_amount' => '5000',
                'cost_price_amount' => '2000',
                'status' => 'ACTIVE',
            ]],
        ]))
        ->assertCreated()
        ->assertJsonPath('options.0.cost_price.amount', '2000')
        ->json();

    $optionId = $created['options'][0]['id'];

    // A rename says nothing about cost, so the cost survives it.
    $this->actingAs($manager, 'sanctum')
        ->putJson('/api/v1/admin/modifier-groups/'.$created['id'], modifierGroupPayload([
            'options' => [[
                'id' => $optionId,
                'name' => 'Thêm trứng ốp la',
                'price_delta_amount' => '5000',
                'status' => 'ACTIVE',
            ]],
        ]))
        ->assertOk()
        ->assertJsonPath('options.0.cost_price.amount', '2000');

    // Sending null is how a shop says "we no longer know".
    $this->actingAs($manager, 'sanctum')
        ->putJson('/api/v1/admin/modifier-groups/'.$created['id'], modifierGroupPayload([
            'options' => [[
                'id' => $optionId,
                'name' => 'Thêm trứng ốp la',
                'price_delta_amount' => '5000',
                'cost_price_amount' => null,
                'status' => 'ACTIVE',
            ]],
        ]))
        ->assertOk()
        ->assertJsonPath('options.0.cost_price', null);

    expect(ModifierOption::query()->where('store_id', $store->id)->sole()->cost_price_amount)->toBeNull();
});

it('reads another store group as missing, not as forbidden', function (): void {
    [, $managerA] = storeWithStaff();

    $created = $this->actingAs($managerA, 'sanctum')
        ->postJson('/api/v1/admin/modifier-groups', modifierGroupPayload())
        ->assertCreated()
        ->json();

    [, $managerB] = storeWithStaff();

    // 404, not 403: whether the id exists elsewhere is not information this
    // store is entitled to (CLAUDE.md section 8).
    $this->actingAs($managerB, 'sanctum')
        ->putJson('/api/v1/admin/modifier-groups/'.$created['id'], modifierGroupPayload())
        ->assertNotFound();
});

it('lists only this store groups', function (): void {
    [, $managerA] = storeWithStaff();

    $this->actingAs($managerA, 'sanctum')
        ->postJson('/api/v1/admin/modifier-groups', modifierGroupPayload())
        ->assertCreated();

    [, $managerB] = storeWithStaff();

    $this->actingAs($managerB, 'sanctum')
        ->getJson('/api/v1/admin/modifier-groups')
        ->assertOk()
        ->assertJsonCount(0, 'items');
});

it('refuses to attach a group belonging to another store', function (): void {
    [, $managerA] = storeWithStaff();

    $foreign = $this->actingAs($managerA, 'sanctum')
        ->postJson('/api/v1/admin/modifier-groups', modifierGroupPayload())
        ->assertCreated()
        ->json();

    [, $managerB] = storeWithStaff();

    $this->actingAs($managerB, 'sanctum')
        ->postJson('/api/v1/admin/products', productPayload([
            'modifier_group_ids' => [$foreign['id']],
        ]))
        ->assertStatus(422);
});

it('attaches groups to a product, in the order the form sent them', function (): void {
    [$store, $manager] = storeWithStaff();

    $topping = $this->actingAs($manager, 'sanctum')
        ->postJson('/api/v1/admin/modifier-groups', modifierGroupPayload())
        ->json();

    $filling = $this->actingAs($manager, 'sanctum')
        ->postJson('/api/v1/admin/modifier-groups', modifierGroupPayload([
            'name' => 'Nhân bánh',
            'min_select' => 1,
            'max_select' => 1,
            'options' => [['name' => 'Pate', 'price_delta_amount' => '0', 'status' => 'ACTIVE']],
        ]))
        ->json();

    $product = $this->actingAs($manager, 'sanctum')
        ->postJson('/api/v1/admin/products', productPayload([
            'modifier_group_ids' => [$filling['id'], $topping['id']],
        ]))
        ->assertCreated()
        ->assertJsonPath('modifier_groups.0.name', 'Nhân bánh')
        ->assertJsonPath('modifier_groups.1.name', 'Topping')
        ->json();

    expect(ProductModifierGroup::query()
        ->where('product_id', $product['id'])
        ->orderBy('sort_order')
        ->pluck('modifier_group_id')
        ->all())->toBe([$filling['id'], $topping['id']])
        ->and(ModifierGroup::query()->where('store_id', $store->id)->count())->toBe(2);
});

it('keeps a product attachments when an edit does not mention them', function (): void {
    [, $manager] = storeWithStaff();

    $group = $this->actingAs($manager, 'sanctum')
        ->postJson('/api/v1/admin/modifier-groups', modifierGroupPayload())
        ->json();

    $product = $this->actingAs($manager, 'sanctum')
        ->postJson('/api/v1/admin/products', productPayload([
            'modifier_group_ids' => [$group['id']],
        ]))
        ->json();

    // A rename has nothing to say about modifiers. Treating the absent key
    // as "detach everything" would silently strip the toppings off a dish.
    $this->actingAs($manager, 'sanctum')
        ->putJson('/api/v1/admin/products/'.$product['id'], array_diff_key(productPayload([
            'name' => 'Bánh mì pate trứng đặc biệt',
            'category_id' => $product['category_id'],
            'variants' => [[
                'id' => $product['variants'][0]['id'],
                'name' => 'Mặc định',
                'base_price_amount' => '25000',
                'status' => 'ACTIVE',
            ]],
        ]), ['category_name' => null]))
        ->assertOk()
        ->assertJsonCount(1, 'modifier_groups');
});

it('detaches every group when an edit sends an empty list', function (): void {
    [, $manager] = storeWithStaff();

    $group = $this->actingAs($manager, 'sanctum')
        ->postJson('/api/v1/admin/modifier-groups', modifierGroupPayload())
        ->json();

    $product = $this->actingAs($manager, 'sanctum')
        ->postJson('/api/v1/admin/products', productPayload([
            'modifier_group_ids' => [$group['id']],
        ]))
        ->json();

    // An explicit empty array is the one way to say "ask nothing", and it is
    // not the same as leaving the key out.
    $this->actingAs($manager, 'sanctum')
        ->putJson('/api/v1/admin/products/'.$product['id'], array_diff_key(productPayload([
            'category_id' => $product['category_id'],
            'modifier_group_ids' => [],
            'variants' => [[
                'id' => $product['variants'][0]['id'],
                'name' => 'Mặc định',
                'base_price_amount' => '25000',
                'status' => 'ACTIVE',
            ]],
        ]), ['category_name' => null]))
        ->assertOk()
        ->assertJsonCount(0, 'modifier_groups');

    expect(ProductModifierGroup::query()->where('product_id', $product['id'])->count())->toBe(0);
});

it('denies a cashier the right to change catalog master data', function (): void {
    [, $cashier] = storeWithStaff('CASHIER');

    $this->actingAs($cashier, 'sanctum')
        ->postJson('/api/v1/admin/modifier-groups', modifierGroupPayload())
        ->assertForbidden();
});

it('lets an option be removed and re-added under the same name', function (): void {
    [, $manager] = storeWithStaff();

    $created = $this->actingAs($manager, 'sanctum')
        ->postJson('/api/v1/admin/modifier-groups', modifierGroupPayload())
        ->json();

    // No ids: both old options retire and two new rows take their names.
    $this->actingAs($manager, 'sanctum')
        ->putJson('/api/v1/admin/modifier-groups/'.$created['id'], modifierGroupPayload())
        ->assertOk();

    // The retired rows share names with the live ones and must still load.
    $this->actingAs($manager, 'sanctum')
        ->getJson('/api/v1/admin/modifier-groups')
        ->assertOk()
        ->assertJsonCount(4, 'items.0.options');
});
