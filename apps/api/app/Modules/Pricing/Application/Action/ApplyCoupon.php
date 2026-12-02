<?php

declare(strict_types=1);

namespace App\Modules\Pricing\Application\Action;

use App\Modules\Pricing\Application\DTO\AppliedCoupon;
use App\Modules\Pricing\Domain\Contract\CouponRedemptionLedger;
use App\Modules\Pricing\Domain\Contract\CouponRepository;
use App\Modules\Pricing\Domain\Entity\Coupon;
use App\Shared\Domain\ValueObject\Money;
use Carbon\CarbonImmutable;

/**
 * Pricing's exported answer to "what does this code take off?".
 *
 * `quote` only looks. `claim` locks the coupon row first, so two checkouts
 * cannot both take the last use; it and `redeem` belong inside the order's
 * transaction (CLAUDE.md section 6). The subtotal is always one the server
 * priced itself.
 */
final readonly class ApplyCoupon
{
    public function __construct(
        private CouponRepository $coupons,
        private CouponRedemptionLedger $ledger,
    ) {}

    public function quote(string $storeId, string $code, Money $subtotal): AppliedCoupon
    {
        return $this->applied($this->coupons->findByCode($storeId, $code), $subtotal);
    }

    public function claim(string $storeId, string $code, Money $subtotal): AppliedCoupon
    {
        return $this->applied($this->coupons->lockByCode($storeId, $code), $subtotal);
    }

    public function redeem(string $storeId, AppliedCoupon $coupon, string $orderId): void
    {
        $this->ledger->record($storeId, $coupon->couponId, $orderId, $coupon->code, $coupon->discount);
    }

    /** For an order that was cancelled or expired. Safe to repeat. */
    public function release(string $storeId, string $orderId): void
    {
        $this->ledger->release($storeId, $orderId);
    }

    private function applied(?Coupon $coupon, Money $subtotal): AppliedCoupon
    {
        if ($coupon === null) {
            throw Coupon::notApplicable('Mã giảm giá không tồn tại hoặc đã ngừng áp dụng.');
        }

        $discount = $coupon->discountOn($subtotal, CarbonImmutable::now());

        return new AppliedCoupon((string) $coupon->id, $coupon->code, $coupon->description, $discount);
    }
}
