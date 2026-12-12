<?php

declare(strict_types=1);

use App\Modules\Loyalty\Domain\Enum\EntryType;
use App\Modules\Loyalty\Infrastructure\Persistence\Model\LedgerEntryModel;
use App\Modules\Store\Infrastructure\Persistence\Model\Store;
use App\Shared\Infrastructure\Persistence\Model\AuditLog;
use Database\Seeders\RolePermissionSeeder;

/*
 * Crediting points by hand. `earnFor()` and `storeWithStaff()` are shared
 * helpers from AdminLoyaltyMemberTest.php and AdminProductTest.php.
 */

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
});

it('credits points by hand, counts them toward balance and lifetime, and audits it', function (): void {
    [$store, $manager] = storeWithStaff();
    earnFor($store->id, '0909000050', 'Khách', 20);

    $this->actingAs($manager, 'sanctum')
        ->postJson('/api/v1/admin/loyalty/members/0909000050/adjust', ['points' => 15, 'note' => 'Tặng sinh nhật'])
        ->assertCreated()
        ->assertJsonPath('type', 'ADJUST')
        ->assertJsonPath('points', 15)
        ->assertJsonPath('note', 'Tặng sinh nhật');

    $entry = LedgerEntryModel::query()->where('type', EntryType::Adjust)->sole();
    expect($entry->actor_id)->toBe($manager->id)
        ->and(AuditLog::query()->where('action', 'loyalty.points.adjust')->count())->toBe(1);

    $this->actingAs($manager, 'sanctum')
        ->getJson('/api/v1/admin/loyalty/members/0909000050')
        ->assertOk()
        ->assertJsonPath('balance', 35)
        ->assertJsonPath('lifetime_earned_points', 35);
});

it('requires a reason and a positive whole number of points', function (array $payload): void {
    [$store, $manager] = storeWithStaff();
    earnFor($store->id, '0909000051', 'Khách', 20);

    $this->actingAs($manager, 'sanctum')
        ->postJson('/api/v1/admin/loyalty/members/0909000051/adjust', $payload)
        ->assertStatus(422);

    expect(LedgerEntryModel::query()->where('type', EntryType::Adjust)->count())->toBe(0);
})->with([
    'no reason' => [['points' => 5]],
    'zero' => [['points' => 0, 'note' => 'Thử']],
    'negative' => [['points' => -5, 'note' => 'Trừ điểm']],
    'fraction' => [['points' => 1.5, 'note' => 'Lẻ']],
    'too many' => [['points' => 100_001, 'note' => 'Quá lớn']],
]);

it('refuses a phone the store has never seen', function (): void {
    [, $manager] = storeWithStaff();

    $this->actingAs($manager, 'sanctum')
        ->postJson('/api/v1/admin/loyalty/members/0909999999/adjust', ['points' => 5, 'note' => 'Nhầm số'])
        ->assertNotFound();

    expect(LedgerEntryModel::query()->count())->toBe(0);
});

it('does not see another store\'s customer', function (): void {
    [, $manager] = storeWithStaff();
    $otherStore = Store::factory()->create();
    earnFor($otherStore->id, '0909000052', 'Khách', 20);

    $this->actingAs($manager, 'sanctum')
        ->postJson('/api/v1/admin/loyalty/members/0909000052/adjust', ['points' => 5, 'note' => 'Khác cửa hàng'])
        ->assertNotFound();
});

it('keeps cashiers and kitchen staff out', function (string $role): void {
    [$store, $staff] = storeWithStaff($role);
    earnFor($store->id, '0909000053', 'Khách', 20);

    $this->actingAs($staff, 'sanctum')
        ->postJson('/api/v1/admin/loyalty/members/0909000053/adjust', ['points' => 5, 'note' => 'Thử quyền'])
        ->assertForbidden();
})->with(['CASHIER', 'KITCHEN_STAFF']);

it('refuses an unauthenticated caller', function (): void {
    $this->postJson('/api/v1/admin/loyalty/members/0909000054/adjust', ['points' => 5, 'note' => 'Ẩn danh'])
        ->assertUnauthorized();
});
