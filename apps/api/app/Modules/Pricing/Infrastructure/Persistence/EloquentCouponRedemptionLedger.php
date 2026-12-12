<?php

declare(strict_types=1);

namespace App\Modules\Pricing\Infrastructure\Persistence;

use App\Modules\Pricing\Domain\Contract\CouponRedemptionLedger;
use App\Modules\Pricing\Infrastructure\Persistence\Model\Coupon as CouponModel;
use App\Modules\Pricing\Infrastructure\Persistence\Model\CouponRedemption as RedemptionModel;
use App\Shared\Domain\ValueObject\Money;
use Carbon\CarbonImmutable;

final class EloquentCouponRedemptionLedger implements CouponRedemptionLedger
{
    public function record(string $storeId, string $couponId, string $orderId, string $code, Money $discount): void
    {
        CouponModel::query()
            ->where('store_id', $storeId)
            ->whereKey($couponId)
            ->increment('redeemed_count');

        RedemptionModel::query()->create([
            'store_id' => $storeId,
            'coupon_id' => $couponId,
            'order_id' => $orderId,
            'code' => $code,
            'discount_amount' => $discount->amount,
        ]);
    }

    public function release(string $storeId, string $orderId): bool
    {
        $redemption = RedemptionModel::query()
            ->where('store_id', $storeId)
            ->where('order_id', $orderId)
            ->whereNull('released_at')
            ->lockForUpdate()
            ->first();

        if ($redemption === null) {
            return false;
        }

        $redemption->forceFill(['released_at' => CarbonImmutable::now()])->save();

        CouponModel::query()
            ->where('store_id', $storeId)
            ->whereKey($redemption->coupon_id)
            ->decrement('redeemed_count');

        return true;
    }
}
