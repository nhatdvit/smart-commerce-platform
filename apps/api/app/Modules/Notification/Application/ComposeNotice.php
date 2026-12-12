<?php

declare(strict_types=1);

namespace App\Modules\Notification\Application;

use App\Modules\Notification\Application\DTO\Notice;
use App\Modules\Notification\Domain\ValueObject\Audience;
use App\Modules\Notification\Domain\ValueObject\PushMessage;

/**
 * Turns a domain event into a notification, or into nothing.
 *
 * Everything needed is in the event payload, so this module reads no other
 * module's tables and the text describes what was true when it happened.
 *
 * The shop hears about a new order, a reported transfer and a customer's own
 * cancellation. The customer hears that the shop accepted the order, that it
 * is ready, and that the shop cancelled it.
 */
final class ComposeNotice
{
    public const array HANDLED_EVENTS = ['order.created', 'order.status-changed', 'payment.transfer-reported'];

    /** @param array<array-key, mixed> $payload */
    public function fromEvent(string $eventType, array $payload): ?Notice
    {
        $storeId = $this->text($payload, 'store_id');
        $orderId = $this->text($payload, 'order_id');
        $code = $this->text($payload, 'order_code');

        if ($storeId === '' || $orderId === '' || $code === '') {
            return null;
        }

        return match ($eventType) {
            'order.created' => $this->staff($storeId, $orderId, 'orders/new', 'Đơn mới '.$code, sprintf(
                '%s · %s',
                $this->money($payload, 'total_amount'),
                $this->text($payload, 'payment_method') === 'CASH' ? 'Tiền mặt' : 'Chuyển khoản',
            )),
            'payment.transfer-reported' => $this->staff($storeId, $orderId, 'payments', 'Khách báo đã chuyển khoản', sprintf(
                'Đơn %s · %s. Hãy kiểm tra tài khoản ngân hàng trước khi xác nhận.',
                $code,
                $this->money($payload, 'amount'),
            )),
            'order.status-changed' => $this->statusChange($storeId, $orderId, $code, $payload),
            default => null,
        };
    }

    /** @param array<array-key, mixed> $payload */
    private function statusChange(string $storeId, string $orderId, string $code, array $payload): ?Notice
    {
        $to = $this->text($payload, 'to');
        $reason = $this->text($payload, 'reason');

        if (($payload['by_customer'] ?? false) === true) {
            return $to === 'CANCELLED'
                ? $this->staff($storeId, $orderId, 'orders', 'Khách đã hủy đơn '.$code, $reason === '' ? 'Không kèm lý do.' : 'Lý do: '.$reason)
                : null;
        }

        return match ($to) {
            'CONFIRMED' => $this->customer($storeId, $orderId, 'Quán đã nhận đơn '.$code, 'Quán sẽ báo bạn khi món sẵn sàng.'),
            'READY' => $this->customer($storeId, $orderId, 'Đơn '.$code.' đã sẵn sàng', $this->text($payload, 'fulfillment_type') === 'DELIVERY'
                ? 'Quán sẽ giao đến bạn.'
                : 'Mời bạn đến quán nhận món.'),
            'CANCELLED' => $this->customer($storeId, $orderId, 'Quán đã hủy đơn '.$code, $reason === '' ? 'Vui lòng liên hệ quán.' : 'Lý do: '.$reason),
            default => null,
        };
    }

    private function staff(string $storeId, string $orderId, string $path, string $title, string $body): Notice
    {
        return new Notice(Audience::Staff, $storeId, $storeId, new PushMessage($title, $this->shorten($body), $path, 'order-'.$orderId));
    }

    private function customer(string $storeId, string $orderId, string $title, string $body): Notice
    {
        return new Notice(Audience::Customer, $storeId, $orderId, new PushMessage($title, $this->shorten($body), 'orders', 'order-'.$orderId));
    }

    private function shorten(string $body): string
    {
        return mb_strlen($body) > 180 ? mb_substr($body, 0, 179).'…' : $body;
    }

    /** @param array<array-key, mixed> $payload */
    private function text(array $payload, string $key): string
    {
        $value = $payload[$key] ?? null;

        return is_string($value) ? trim($value) : '';
    }

    /** @param array<array-key, mixed> $payload */
    private function money(array $payload, string $key): string
    {
        $value = $payload[$key] ?? null;

        return number_format(is_numeric($value) ? (int) $value : 0, 0, ',', '.').'đ';
    }
}
