<?php

declare(strict_types=1);

namespace App\Modules\Pricing\Infrastructure\Persistence\Model;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Row mapper for `coupon_redemptions`.
 *
 * @property string $id
 * @property string $store_id
 * @property string $coupon_id
 * @property string $order_id
 * @property string $code
 * @property int $discount_amount
 * @property \Carbon\CarbonImmutable|null $released_at
 */
final class CouponRedemption extends Model
{
    use HasUuids;

    protected $table = 'coupon_redemptions';

    protected $fillable = [
        'store_id',
        'coupon_id',
        'order_id',
        'code',
        'discount_amount',
        'released_at',
    ];

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'discount_amount' => 'integer',
            'released_at' => 'immutable_datetime',
        ];
    }
}
