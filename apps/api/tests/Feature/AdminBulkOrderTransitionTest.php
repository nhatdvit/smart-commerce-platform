<?php

declare(strict_types=1);

use App\Modules\Order\Domain\Enum\OrderStatus;
use App\Modules\Order\Infrastructure\Persistence\Model\Order;
use App\Modules\Order\Infrastructure\Persistence\Model\OrderItem;
use App\Modules\Order\Infrastructure\Persistence\Model\OrderStatusChange;
use App\Modules\Payment\Domain\Enum\PaymentMethod;
use App\Modules\Payment\Domain\Enum\PaymentStatus;
use App\Modules\Payment\Infrastructure\Persistence\Model\Payment;
use App\Modules\Store\Infrastructure\Persistence\Model\Store;
use App\Shared\Infrastructure\Persistence\Model\AuditLog;
use App\Shared\Infrastructure\Persistence\Model\OutboxEvent;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Str;

/*
 * Moving several orders at once, against real MariaDB.
 *
 * One request is one write against the `commerce-write` limit, which is the
 * reason the endpoint exists; each order inside it still goes through the
 * single-order use case. These tests pin the two things a batch could get
 * wrong: that it never skips a rule the single endpoint enforces, and that one
 * refused order never undoes or blocks the rest.
 *
 * `orderInStore()` lives in AdminOrderTest.php and `storeWithStaff()` in
 * AdminProductTest.php; Pest loads every file in the suite, so helpers are
 * shared rather than duplicated.
 */

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
});

it('moves every ticked order in one request', function (): void {
    [$store, $manager] = storeWithStaff();
    $first = orderInStore($store->id);
    $second = orderInStore($store->id);

    $this->actingAs($manager, 'sanctum')
        ->postJson('/api/v1/admin/orders/status', [
            'order_ids' => [$first->id, $second->id],
            'to_status' => 'CONFIRMED',
        ])
        ->assertOk()
        ->assertJsonCount(2, 'moved')
        ->assertJsonCount(0, 'failed')
        ->assertJsonPath('moved.0.id', $first->id)
        ->assertJsonPath('moved.0.status', 'CONFIRMED')
        ->assertJsonPath('moved.1.id', $second->id)
        // The open counts come back so the badge is right without a second read.
        ->assertJsonPath('status_counts.CONFIRMED', 2)
        ->assertJsonPath('status_counts.PLACED', 0);

    expect($first->refresh()->status)->toBe(OrderStatus::Confirmed)
        ->and($second->refresh()->status)->toBe(OrderStatus::Confirmed)
        // Each move is its own history row, audit line and outbox event, exactly
        // as if the operator had tapped the two orders one at a time.
        ->and(OrderStatusChange::query()->count())->toBe(2)
        ->and(AuditLog::query()->where('action', 'order.order.transition')->count())->toBe(2)
        ->and(OutboxEvent::query()->where('event_type', 'order.status-changed')->count())->toBe(2);
});

it('reports an order that has moved on and still moves the rest', function (): void {
    [$store, $manager] = storeWithStaff();
    $stale = orderInStore($store->id, OrderStatus::Preparing);
    $fresh = orderInStore($store->id);

    // The screen showed both as waiting; the first was confirmed and sent to
    // the kitchen on another device in the meantime. That order is a conflict
    // to report, not a reason to refuse the other one or to drag the stale one
    // somewhere nobody chose.
    $this->actingAs($manager, 'sanctum')
        ->postJson('/api/v1/admin/orders/status', [
            'order_ids' => [$stale->id, $fresh->id],
            'to_status' => 'CONFIRMED',
        ])
        ->assertOk()
        ->assertJsonCount(1, 'moved')
        ->assertJsonPath('moved.0.id', $fresh->id)
        ->assertJsonCount(1, 'failed')
        ->assertJsonPath('failed.0.id', $stale->id)
        ->assertJsonPath('failed.0.order_code', $stale->order_code)
        ->assertJsonPath('failed.0.code', 'INVALID_STATE_TRANSITION');

    expect($stale->refresh()->status)->toBe(OrderStatus::Preparing)
        ->and($fresh->refresh()->status)->toBe(OrderStatus::Confirmed);
});

it('applies the same transfer rules to a batch as to one order', function (): void {
    [$store, $manager] = storeWithStaff();
    $unreported = orderInStore(
        $store->id,
        OrderStatus::PendingPayment,
        method: PaymentMethod::BankTransfer,
    );
    $reported = Order::factory()->inStore($store->id)->status(OrderStatus::PendingPayment)->totalling(30_000)->create();
    OrderItem::factory()->on($reported->id, $store->id)->quantity(1)->create([
        'product_name' => 'Xôi gà',
        'unit_price_amount' => 30_000,
    ]);
    Payment::factory()->on($reported->id, $store->id, $reported->order_code, 30_000)
        ->reportedByCustomer()
        ->create();

    // A batch is not a way round "nobody has said they transferred": the
    // untouched transfer order is refused with the reason the single endpoint
    // gives, and the reported one is confirmed alongside it.
    $this->actingAs($manager, 'sanctum')
        ->postJson('/api/v1/admin/orders/status', [
            'order_ids' => [$unreported->id, $reported->id],
            'to_status' => 'CONFIRMED',
        ])
        ->assertOk()
        ->assertJsonPath('moved.0.id', $reported->id)
        ->assertJsonPath('failed.0.id', $unreported->id)
        ->assertJsonPath('failed.0.code', 'INVALID_STATE_TRANSITION')
        ->assertJsonPath('failed.0.message', 'Chỉ có thể xác nhận đơn này sau khi khách đã báo chuyển khoản.');

    expect($unreported->refresh()->status)->toBe(OrderStatus::PendingPayment)
        ->and($reported->refresh()->status)->toBe(OrderStatus::Confirmed)
        // Confirming an order never touches its payment.
        ->and(Payment::query()->where('order_id', $reported->id)->sole()->status)->toBe(PaymentStatus::Processing);
});

it('will not place a transfer order by hand in a batch either', function (): void {
    [$store, $manager] = storeWithStaff();
    $order = orderInStore(
        $store->id,
        OrderStatus::PendingPayment,
        method: PaymentMethod::BankTransfer,
    );

    $this->actingAs($manager, 'sanctum')
        ->postJson('/api/v1/admin/orders/status', [
            'order_ids' => [$order->id],
            'to_status' => 'PLACED',
        ])
        ->assertOk()
        ->assertJsonCount(0, 'moved')
        ->assertJsonPath('failed.0.code', 'INVALID_STATE_TRANSITION');

    expect($order->refresh()->status)->toBe(OrderStatus::PendingPayment);
});

it('cancels a batch with one reason recorded against every order', function (): void {
    [$store, $manager] = storeWithStaff();
    $first = orderInStore($store->id);
    $second = orderInStore($store->id);

    $this->actingAs($manager, 'sanctum')
        ->postJson('/api/v1/admin/orders/status', [
            'order_ids' => [$first->id, $second->id],
            'to_status' => 'CANCELLED',
            'reason' => 'Hết món',
        ])
        ->assertOk()
        ->assertJsonCount(2, 'moved');

    expect($first->refresh()->status)->toBe(OrderStatus::Cancelled)
        ->and($second->refresh()->status)->toBe(OrderStatus::Cancelled)
        ->and(OrderStatusChange::query()->where('reason', 'Hết món')->count())->toBe(2);
});

it('requires a reason before cancelling a batch', function (): void {
    [$store, $manager] = storeWithStaff();
    $order = orderInStore($store->id);

    // Refused once, up front, rather than as one identical failure per order.
    $this->actingAs($manager, 'sanctum')
        ->postJson('/api/v1/admin/orders/status', [
            'order_ids' => [$order->id],
            'to_status' => 'CANCELLED',
        ])
        ->assertStatus(422)
        ->assertJsonPath('code', 'VALIDATION_FAILED')
        ->assertJsonPath('details.0.field', 'reason');

    expect($order->refresh()->status)->toBe(OrderStatus::Placed);
});

it('reports an order of another store as not found and touches nothing of theirs', function (): void {
    [$store, $manager] = storeWithStaff();
    $ours = orderInStore($store->id);
    $theirs = orderInStore(Store::factory()->create()->id);

    $this->actingAs($manager, 'sanctum')
        ->postJson('/api/v1/admin/orders/status', [
            'order_ids' => [$theirs->id, $ours->id],
            'to_status' => 'CONFIRMED',
        ])
        ->assertOk()
        ->assertJsonPath('moved.0.id', $ours->id)
        ->assertJsonPath('failed.0.id', $theirs->id)
        // The same answer as for an id that does not exist: a batch is not a
        // way to ask whether an id exists in another store.
        ->assertJsonPath('failed.0.code', 'RESOURCE_NOT_FOUND')
        ->assertJsonPath('failed.0.order_code', null);

    expect($theirs->refresh()->status)->toBe(OrderStatus::Placed);
});

it('holds kitchen staff to the same limits inside a batch', function (): void {
    [$store, $kitchen] = storeWithStaff('KITCHEN_STAFF');
    $confirmed = orderInStore($store->id, OrderStatus::Confirmed);
    $ready = orderInStore($store->id, OrderStatus::Ready);

    // A cook may start preparing; completing an order is not theirs to do,
    // alone or in a group. The route admits them because some moves are
    // theirs, and the per-order check is what keeps the rest closed.
    $this->actingAs($kitchen, 'sanctum')
        ->postJson('/api/v1/admin/orders/status', [
            'order_ids' => [$confirmed->id],
            'to_status' => 'PREPARING',
        ])
        ->assertOk()
        ->assertJsonPath('moved.0.status', 'PREPARING');

    $this->actingAs($kitchen, 'sanctum')
        ->postJson('/api/v1/admin/orders/status', [
            'order_ids' => [$ready->id],
            'to_status' => 'COMPLETED',
        ])
        ->assertOk()
        ->assertJsonCount(0, 'moved')
        ->assertJsonPath('failed.0.code', 'FORBIDDEN');

    expect($ready->refresh()->status)->toBe(OrderStatus::Ready);
});

it('validates the batch before moving anything', function (): void {
    [$store, $manager] = storeWithStaff();
    $order = orderInStore($store->id);
    $tooMany = array_map(static fn (): string => (string) Str::uuid(), range(1, 51));

    $this->actingAs($manager, 'sanctum')
        ->postJson('/api/v1/admin/orders/status', ['order_ids' => [], 'to_status' => 'CONFIRMED'])
        ->assertStatus(422)
        ->assertJsonPath('details.0.field', 'order_ids');

    $this->actingAs($manager, 'sanctum')
        ->postJson('/api/v1/admin/orders/status', ['order_ids' => $tooMany, 'to_status' => 'CONFIRMED'])
        ->assertStatus(422)
        ->assertJsonPath('details.0.field', 'order_ids');

    $this->actingAs($manager, 'sanctum')
        ->postJson('/api/v1/admin/orders/status', ['order_ids' => ['not-a-uuid'], 'to_status' => 'CONFIRMED'])
        ->assertStatus(422);

    $this->actingAs($manager, 'sanctum')
        ->postJson('/api/v1/admin/orders/status', [
            'order_ids' => [$order->id, $order->id],
            'to_status' => 'CONFIRMED',
        ])
        ->assertStatus(422);

    $this->actingAs($manager, 'sanctum')
        ->postJson('/api/v1/admin/orders/status', ['order_ids' => [$order->id], 'to_status' => 'SHIPPED'])
        ->assertStatus(422);

    expect($order->refresh()->status)->toBe(OrderStatus::Placed);
});

it('refuses an unauthenticated batch', function (): void {
    [$store] = storeWithStaff();
    $order = orderInStore($store->id);

    $this->postJson('/api/v1/admin/orders/status', [
        'order_ids' => [$order->id],
        'to_status' => 'CONFIRMED',
    ])->assertUnauthorized();
});
