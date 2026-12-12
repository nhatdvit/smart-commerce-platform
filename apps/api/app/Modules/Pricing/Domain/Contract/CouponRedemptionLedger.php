<?php

declare(strict_types=1);

namespace App\Modules\Pricing\Domain\Contract;

use App\Shared\Domain\ValueObject\Money;

/**
 * Who used a code. Writes keep `coupons.redeemed_count` and the log in step,
 * and must run inside the caller's transaction.
 */
interface CouponRedemptionLedger
{
    /** Counts one use of the code against this order. */
    public function record(string $storeId, string $couponId, string $orderId, string $code, Money $discount): void;

    /**
     * Gives the order's use back. False when it used no code, or already gave
     * it back - safe to repeat.
     */
    public function release(string $storeId, string $orderId): bool;
}
