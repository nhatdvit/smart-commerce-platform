<?php

declare(strict_types=1);

namespace App\Modules\Order\Application\DTO;

use App\Modules\Order\Domain\ValueObject\OrderTotals;
use App\Modules\Pricing\Application\DTO\AppliedCoupon;

/** What a basket would cost with a code, without placing anything. */
final readonly class OrderQuote
{
    public function __construct(
        public AppliedCoupon $coupon,
        public OrderTotals $totals,
    ) {}
}
