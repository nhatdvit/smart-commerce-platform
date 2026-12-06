<?php

declare(strict_types=1);

namespace App\Modules\Payment\Application\Contract;

/**
 * Told, in the same request, that a payment has just been confirmed.
 *
 * Owned by Payment and implemented by whoever cares, so Payment does not
 * depend on Order. This is a shortcut, not the guarantee: the
 * `payment.confirmed` outbox event is still recorded and is what recovers if
 * the immediate call fails. Implementations must therefore be idempotent and
 * must not throw - the money is already committed by the time they run.
 */
interface ReactsToConfirmedPayment
{
    public function paymentConfirmed(string $storeId, string $orderId): void;
}
