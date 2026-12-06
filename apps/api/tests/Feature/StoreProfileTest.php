<?php

declare(strict_types=1);

use App\Modules\Store\Infrastructure\Persistence\Model\Store;
use App\Shared\Infrastructure\Persistence\Model\AuditLog;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/*
 * The shop's contact details: phone, email, address, social links.
 *
 * Read by anyone through `GET /store` (it is what the storefront footer
 * shows), changed only by an owner through `PUT /admin/store/profile`.
 *
 * `storeWithStaff()` lives in AdminProductTest.php; Pest loads every file in
 * the suite, so helpers are shared rather than duplicated.
 */

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
});

/** @param array<string, mixed> $overrides @return array<string, mixed> */
function profilePayload(array $overrides = []): array
{
    return array_replace([
        'phone' => '0901234567',
        'email' => 'hello@bepnhaminh.vn',
        'address' => '12 Nguyễn Trãi, Quận 1, TP.HCM',
        'address_note' => 'Hẻm 42, cạnh trường tiểu học',
        'facebook_url' => 'https://facebook.com/bepnhaminh',
        'zalo_url' => 'https://zalo.me/0901234567',
        'tiktok_url' => 'https://www.tiktok.com/@bepnhaminh',
        'instagram_url' => null,
        'youtube_url' => null,
    ], $overrides);
}

it('shows the shop details to anyone, with no sign-in', function (): void {
    $store = Store::factory()->create([
        'phone' => '0901234567',
        'address' => '12 Nguyễn Trãi',
        'zalo_url' => 'https://zalo.me/0901234567',
    ]);
    config(['commerce.default_store_slug' => $store->slug]);

    $this->getJson('/api/v1/store')
        ->assertOk()
        ->assertJsonPath('name', $store->name)
        ->assertJsonPath('phone', '0901234567')
        ->assertJsonPath('address', '12 Nguyễn Trãi')
        ->assertJsonPath('social.zalo_url', 'https://zalo.me/0901234567')
        // Every key is always present, so the footer never has to guess
        // whether a missing one means "not set" or "an older response".
        ->assertJsonPath('social.facebook_url', null)
        ->assertJsonPath('social.tiktok_url', null)
        ->assertJsonPath('email', null)
        // An operator's question, not a customer's.
        ->assertJsonMissingPath('updated_at');
});

it('lets an owner set the details, and reads them back publicly', function (): void {
    [$store, $owner] = storeWithStaff('STORE_OWNER');

    $this->actingAs($owner, 'sanctum')
        ->putJson('/api/v1/admin/store/profile', profilePayload())
        ->assertOk()
        ->assertJsonPath('phone', '0901234567')
        ->assertJsonPath('email', 'hello@bepnhaminh.vn')
        ->assertJsonPath('address_note', 'Hẻm 42, cạnh trường tiểu học')
        ->assertJsonPath('social.facebook_url', 'https://facebook.com/bepnhaminh')
        ->assertJsonPath('social.instagram_url', null)
        ->assertJsonStructure(['updated_at']);

    expect($store->refresh()->zalo_url)->toBe('https://zalo.me/0901234567');

    // The same data, by the public read the storefront uses.
    app()->forgetScopedInstances();
    $this->app['auth']->forgetGuards();

    $this->getJson('/api/v1/store')
        ->assertOk()
        ->assertJsonPath('social.tiktok_url', 'https://www.tiktok.com/@bepnhaminh')
        ->assertJsonPath('address', '12 Nguyễn Trãi, Quận 1, TP.HCM');
});

it('clears a channel that is sent as blank or null, rather than keeping the old value', function (): void {
    [$store, $owner] = storeWithStaff('STORE_OWNER');
    $store->forceFill(['facebook_url' => 'https://facebook.com/old', 'phone' => '0900000000'])->save();

    // Whole replacement, not a patch: blank and null both mean "no value".
    $this->actingAs($owner, 'sanctum')
        ->putJson('/api/v1/admin/store/profile', profilePayload([
            'facebook_url' => '   ',
            'phone' => null,
        ]))
        ->assertOk()
        ->assertJsonPath('social.facebook_url', null)
        ->assertJsonPath('phone', null);

    // NULL in the column, not an empty string that would render as a dead link.
    expect(Store::query()->whereKey($store->id)->value('facebook_url'))->toBeNull();
});

it('audits what changed, and only what changed', function (): void {
    [$store, $owner] = storeWithStaff('STORE_OWNER');
    $store->forceFill(['phone' => '0900000000', 'address' => 'Số 1'])->save();

    $this->actingAs($owner, 'sanctum')
        ->putJson('/api/v1/admin/store/profile', profilePayload([
            'phone' => '0911111111',
            'address' => 'Số 1',
        ]))
        ->assertOk();

    $entry = AuditLog::query()
        ->where('action', 'store.profile.update')
        ->where('store_id', $store->id)
        ->sole();

    expect($entry->actor_id)->toBe($owner->id)
        ->and($entry->changes['phone'])->toBe(['before' => '0900000000', 'after' => '0911111111'])
        // Untouched fields are not noise in the trail.
        ->and($entry->changes)->not->toHaveKey('address');
});

it('writes no audit row when nothing moved', function (): void {
    [$store, $owner] = storeWithStaff('STORE_OWNER');

    $this->actingAs($owner, 'sanctum')->putJson('/api/v1/admin/store/profile', profilePayload())->assertOk();
    app()->forgetScopedInstances();
    $this->actingAs($owner, 'sanctum')->putJson('/api/v1/admin/store/profile', profilePayload())->assertOk();

    // The first save changed things from the factory's defaults; the second
    // saved the identical profile and must not add a second row.
    expect(AuditLog::query()->where('action', 'store.profile.update')->where('store_id', $store->id)->count())->toBe(1);
});

it('refuses a store manager changing the details: that is the owner decision', function (): void {
    [$store, $manager] = storeWithStaff('STORE_MANAGER');
    $before = $store->phone;

    $this->actingAs($manager, 'sanctum')
        ->putJson('/api/v1/admin/store/profile', profilePayload())
        ->assertForbidden();

    expect($store->refresh()->phone)->toBe($before);
});

it('lets a store manager read the details, though not change them', function (): void {
    [$store, $manager] = storeWithStaff('STORE_MANAGER');

    $this->actingAs($manager, 'sanctum')
        ->getJson('/api/v1/admin/store/profile')
        ->assertOk()
        ->assertJsonPath('id', $store->id);
});

it('refuses an unauthenticated caller on the admin routes', function (): void {
    $this->getJson('/api/v1/admin/store/profile')->assertUnauthorized();
    $this->putJson('/api/v1/admin/store/profile', profilePayload())->assertUnauthorized();
});

it('writes only the signed-in owner store, never another', function (): void {
    [$mine, $owner] = storeWithStaff('STORE_OWNER');
    $theirs = Store::factory()->create(['phone' => '0988888888']);

    $this->actingAs($owner, 'sanctum')
        ->putJson('/api/v1/admin/store/profile', profilePayload(['phone' => '0977777777']))
        ->assertOk();

    expect($mine->refresh()->phone)->toBe('0977777777')
        ->and($theirs->refresh()->phone)->toBe('0988888888');
});

it('refuses a link that is not an http or https URL', function (string $field, string $value): void {
    [$store, $owner] = storeWithStaff('STORE_OWNER');

    $this->actingAs($owner, 'sanctum')
        ->putJson('/api/v1/admin/store/profile', profilePayload([$field => $value]))
        ->assertStatus(422)
        ->assertJsonPath('code', 'VALIDATION_FAILED');

    expect(Store::query()->whereKey($store->id)->value($field))->toBeNull();
})->with([
    'script scheme' => ['facebook_url', 'javascript:alert(1)'],
    'data scheme' => ['zalo_url', 'data:text/html,<script>alert(1)</script>'],
    'no scheme' => ['tiktok_url', 'tiktok.com/@bep'],
    'a bare phone number' => ['zalo_url', '0901234567'],
    'ftp' => ['youtube_url', 'ftp://example.com/x'],
]);

it('refuses a malformed email', function (): void {
    [, $owner] = storeWithStaff('STORE_OWNER');

    $this->actingAs($owner, 'sanctum')
        ->putJson('/api/v1/admin/store/profile', profilePayload(['email' => 'not-an-email']))
        ->assertStatus(422)
        ->assertJsonPath('details.0.field', 'email');
});

it('refuses a value longer than its column', function (): void {
    [, $owner] = storeWithStaff('STORE_OWNER');

    $this->actingAs($owner, 'sanctum')
        ->putJson('/api/v1/admin/store/profile', profilePayload(['address_note' => str_repeat('a', 501)]))
        ->assertStatus(422);
});

it('keeps a non-http link out of the table even when the request layer is bypassed', function (): void {
    // The CHECK constraint is the guarantee that holds if a seeder, a tinker
    // session or a future writer skips the Form Request: these values become
    // an href on the storefront.
    $store = Store::factory()->create();

    expect(fn () => DB::table('stores')->where('id', $store->id)->update(['zalo_url' => 'javascript:alert(1)']))
        ->toThrow(QueryException::class);
});
