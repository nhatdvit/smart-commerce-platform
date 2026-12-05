<?php

declare(strict_types=1);

use App\Modules\Identity\Domain\Enum\MembershipStatus;
use App\Modules\Identity\Infrastructure\Persistence\Model\StoreMember;
use App\Modules\Identity\Infrastructure\Persistence\Model\User;
use App\Modules\Notification\Application\ComposeNotice;
use App\Modules\Notification\Domain\Contract\PushSender;
use App\Modules\Notification\Domain\ValueObject\PushDevice;
use App\Modules\Notification\Domain\ValueObject\PushMessage;
use App\Modules\Notification\Domain\ValueObject\PushResult;
use App\Modules\Notification\Infrastructure\Persistence\Model\PushSubscription;
use App\Modules\Store\Infrastructure\Persistence\Model\Store;
use App\Shared\Infrastructure\Outbox\DispatchPendingOutboxEvents;
use Database\Seeders\RolePermissionSeeder;
use Tests\TestCase;

/*
 * Web Push in both directions. The push services themselves are replaced by a
 * recording sender; everything up to that boundary is real: outbox, queue
 * (sync here), recipients and wording. Checkout helpers live in
 * CheckoutTest.php and `storeWithStaff()` in AdminProductTest.php.
 */

final class RecordingPushSender implements PushSender
{
    /** @var list<array{endpoints: list<string>, message: PushMessage}> */
    public array $sent = [];

    /** @var list<string> */
    public array $gone = [];

    public function isConfigured(): bool
    {
        return true;
    }

    public function send(array $devices, PushMessage $message): PushResult
    {
        $endpoints = array_map(static fn (PushDevice $device): string => $device->endpoint, $devices);
        $this->sent[] = ['endpoints' => $endpoints, 'message' => $message];

        return new PushResult(count($devices), 0, array_values(array_intersect($endpoints, $this->gone)));
    }

    /** @return list<string> */
    public function titles(): array
    {
        return array_map(static fn (array $sent): string => $sent['message']->title, $this->sent);
    }

    /** @return list<string> */
    public function bodies(): array
    {
        return array_map(static fn (array $sent): string => $sent['message']->body, $this->sent);
    }
}

/** @return array{endpoint: string, keys: array{p256dh: string, auth: string}} */
function pushBody(string $name): array
{
    return [
        'endpoint' => 'https://fcm.googleapis.com/fcm/send/'.$name,
        'keys' => ['p256dh' => str_repeat('A', 87), 'auth' => str_repeat('B', 22)],
    ];
}

function publishOutbox(): void
{
    (new DispatchPendingOutboxEvents)();
}

function recordingSender(): RecordingPushSender
{
    $sender = new RecordingPushSender;
    app()->instance(PushSender::class, $sender);

    return $sender;
}

/**
 * A store whose manager has notifications on, and one order placed by a guest.
 *
 * @return array{0: Store, 1: User, 2: string, 3: string} store, staff, order id, guest token
 */
function pushOrder(TestCase $test, string $method = 'CASH'): array
{
    [$store, $staff] = storeWithStaff();
    $method === 'CASH' ? enableCash($store->id) : enableBankTransfer($store->id);
    $item = activeMenuWithItem($store->id, 30_000);

    $test->actingAs($staff)->withHeaders(CHECKOUT_HEADERS)
        ->postJson('/api/v1/admin/push-subscription', pushBody('shop'))
        ->assertNoContent();
    app('auth')->forgetGuards();

    $created = $test->withHeaders(CHECKOUT_HEADERS)
        ->withHeader('Idempotency-Key', idempotencyKey())
        ->postJson('/api/v1/orders', checkoutPayload($item->id, ['payment_method' => $method]))
        ->assertCreated();

    return [$store, $staff, (string) $created->json('order.id'), (string) $created->json('guest_order_token')];
}

function subscribeGuest(TestCase $test, string $orderId, string $token): void
{
    $test->withHeaders(CHECKOUT_HEADERS)->withHeader('X-Guest-Order-Token', $token)
        ->postJson("/api/v1/orders/{$orderId}/push-subscription", pushBody('guest'))
        ->assertNoContent();
}

function staffMoves(TestCase $test, User $staff, string $orderId, string $to, ?string $reason = null): void
{
    $test->actingAs($staff)->withHeaders(CHECKOUT_HEADERS)
        ->postJson("/api/v1/admin/orders/{$orderId}/status", array_filter(['to_status' => $to, 'reason' => $reason]))
        ->assertOk();
    app('auth')->forgetGuards();
}

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
});

it('tells the shop about a new order', function (): void {
    $sender = recordingSender();
    pushOrder($this);
    publishOutbox();

    expect($sender->sent)->toHaveCount(1)
        ->and($sender->sent[0]['endpoints'])->toBe([pushBody('shop')['endpoint']])
        ->and($sender->sent[0]['message']->title)->toStartWith('Đơn mới ')
        ->and($sender->sent[0]['message']->body)->toBe('60.000đ · Tiền mặt')
        ->and($sender->sent[0]['message']->path)->toBe('orders/new');
});

it('tells a guest when the shop accepts, finishes and cancels their order', function (): void {
    $sender = recordingSender();
    [, $staff, $orderId, $token] = pushOrder($this);
    subscribeGuest($this, $orderId, $token);
    publishOutbox();
    $sender->sent = [];

    staffMoves($this, $staff, $orderId, 'CONFIRMED');
    staffMoves($this, $staff, $orderId, 'PREPARING');
    staffMoves($this, $staff, $orderId, 'READY');
    staffMoves($this, $staff, $orderId, 'CANCELLED', 'Hết nguyên liệu');
    publishOutbox();

    // Nothing for PREPARING.
    expect($sender->sent)->toHaveCount(3)
        ->and(implode('|', $sender->titles()))->toContain('đã nhận đơn', 'đã sẵn sàng', 'đã hủy đơn')
        ->and($sender->bodies())->toContain('Lý do: Hết nguyên liệu');

    foreach ($sender->sent as $sent) {
        expect($sent['endpoints'])->toBe([pushBody('guest')['endpoint']]);
    }
});

it('tells the shop, not the customer, when the customer cancels', function (): void {
    $sender = recordingSender();
    [, , $orderId, $token] = pushOrder($this);
    subscribeGuest($this, $orderId, $token);
    publishOutbox();
    $sender->sent = [];

    $this->withHeaders(CHECKOUT_HEADERS)->withHeader('X-Guest-Order-Token', $token)
        ->postJson("/api/v1/orders/{$orderId}/cancel", ['reason' => 'Đặt nhầm'])
        ->assertOk();
    publishOutbox();

    expect($sender->sent)->toHaveCount(1)
        ->and($sender->sent[0]['endpoints'])->toBe([pushBody('shop')['endpoint']])
        ->and($sender->sent[0]['message']->title)->toStartWith('Khách đã hủy đơn ');
});

it('tells the shop once when a customer reports a transfer', function (): void {
    $sender = recordingSender();
    [, , $orderId, $token] = pushOrder($this, 'BANK_TRANSFER');
    publishOutbox();
    $sender->sent = [];

    foreach ([1, 2] as $attempt) {
        $this->withHeaders(CHECKOUT_HEADERS)->withHeader('X-Guest-Order-Token', $token)
            ->postJson("/api/v1/orders/{$orderId}/payment/report-transfer")
            ->assertOk();
        publishOutbox();
    }

    expect($sender->titles())->toBe(['Khách báo đã chuyển khoản']);
});

it('stops telling someone who has left the store', function (): void {
    $sender = recordingSender();
    [$store, $staff] = pushOrder($this);
    StoreMember::query()->where('store_id', $store->id)->where('user_id', $staff->id)
        ->update(['status' => MembershipStatus::Suspended->value]);
    // A queue worker starts each job with a fresh permission cache; the sync
    // queue of a test keeps the one from the registration request.
    app()->forgetScopedInstances();

    publishOutbox();

    expect($sender->sent)->toBe([]);
});

it('drops a device the push service no longer knows, and one that was turned off', function (): void {
    $sender = recordingSender();
    [, , $orderId, $token] = pushOrder($this);
    subscribeGuest($this, $orderId, $token);
    $sender->gone = [pushBody('shop')['endpoint']];
    publishOutbox();

    expect(PushSubscription::query()->pluck('audience')->all())->toBe(['CUSTOMER']);

    $this->withHeaders(CHECKOUT_HEADERS)
        ->postJson('/api/v1/push/unsubscribe', ['endpoint' => pushBody('guest')['endpoint']])
        ->assertNoContent();

    expect(PushSubscription::query()->count())->toBe(0);
});

it('keeps one row for a device that registers twice', function (): void {
    recordingSender();
    [, , $orderId, $token] = pushOrder($this);
    subscribeGuest($this, $orderId, $token);
    subscribeGuest($this, $orderId, $token);

    expect(PushSubscription::query()->where('audience', 'CUSTOMER')->count())->toBe(1);
});

it('refuses to register a device for an order without proof of owning it', function (): void {
    recordingSender();
    [, , $orderId] = pushOrder($this);

    $this->withHeaders(CHECKOUT_HEADERS)
        ->postJson("/api/v1/orders/{$orderId}/push-subscription", pushBody('stranger'))
        ->assertUnauthorized();

    $this->withHeaders(CHECKOUT_HEADERS)->withHeader('X-Guest-Order-Token', 'not-the-token')
        ->postJson("/api/v1/orders/{$orderId}/push-subscription", pushBody('stranger'))
        ->assertNotFound();

    expect(PushSubscription::query()->where('audience', 'CUSTOMER')->count())->toBe(0);
});

it('does not let a signed-out visitor register as the shop', function (): void {
    storeWithStaff();

    $this->withHeaders(CHECKOUT_HEADERS)
        ->postJson('/api/v1/admin/push-subscription', pushBody('intruder'))
        ->assertUnauthorized();
});

it('will only send to the browser vendors push services', function (string $endpoint): void {
    [, $staff] = storeWithStaff();

    $this->actingAs($staff)->withHeaders(CHECKOUT_HEADERS)
        ->postJson('/api/v1/admin/push-subscription', [...pushBody('x'), 'endpoint' => $endpoint])
        ->assertUnprocessable();
})->with([
    'http://fcm.googleapis.com/fcm/send/x',
    'https://127.0.0.1/x',
    'https://fcm.googleapis.com.evil.test/x',
    'https://evilpush.apple.com/x',
    'https://fcm.googleapis.com:8443/x',
    'https://user@fcm.googleapis.com/x',
    'https://evil.test\\@fcm.googleapis.com/x',
]);

it('ignores events it has nothing to say about', function (): void {
    $compose = new ComposeNotice;
    $payload = ['store_id' => 's', 'order_id' => 'o', 'order_code' => 'SCP-1', 'to' => 'COMPLETED'];

    expect($compose->fromEvent('order.status-changed', $payload))->toBeNull()
        ->and($compose->fromEvent('payment.confirmed', $payload))->toBeNull()
        ->and($compose->fromEvent('order.created', []))->toBeNull();
});

it('offers nothing until the server has its keys', function (): void {
    config(['webpush.public_key' => null, 'webpush.private_key' => null]);

    $this->getJson('/api/v1/push/config')
        ->assertOk()
        ->assertExactJson(['enabled' => false, 'public_key' => null]);
});
