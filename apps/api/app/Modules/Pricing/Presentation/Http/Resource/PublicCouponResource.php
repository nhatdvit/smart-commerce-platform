<?php

declare(strict_types=1);

namespace App\Modules\Pricing\Presentation\Http\Resource;

use App\Modules\Pricing\Domain\Entity\Coupon;
use App\Shared\Presentation\Http\IsoTimestamp;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A discount code as a customer sees it on the offers tab.
 *
 * Deliberately smaller than {@see CouponResource}, and the omissions are the
 * point:
 *
 *   - `id` and `store_id` - a customer addresses a code by typing it, so the
 *     internal key has no reason to leave the building.
 *   - `usage_limit`, `redeemed_count`, `remaining_uses` - how much of a
 *     campaign is left is the shop's business, and publishing "3 lượt còn
 *     lại" would both invite a rush and leak how the shop is trading.
 *   - `status` and `availability` - everything in this list is running, by
 *     construction; a state field could only ever say `RUNNING`.
 *
 * What is left is what a customer needs in order to decide: the code, what it
 * takes off, what it asks for, and when it stops.
 *
 * @property-read Coupon $resource
 */
final class PublicCouponResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $coupon = $this->resource;

        return [
            'code' => $coupon->code,
            'description' => $coupon->description,
            'discount_type' => $coupon->discountType->value,
            'discount_value' => $coupon->discountValue,
            'max_discount_amount' => $coupon->maxDiscount?->jsonSerialize(),
            'min_order_amount' => $coupon->minOrder->jsonSerialize(),
            // The only date worth showing: a listed code has already started.
            'ends_at' => IsoTimestamp::of($coupon->endsAt),
        ];
    }
}
