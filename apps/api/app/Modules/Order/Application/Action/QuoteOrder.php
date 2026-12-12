<?php

declare(strict_types=1);

namespace App\Modules\Order\Application\Action;

use App\Modules\Order\Application\DTO\CreateOrderLineInput;
use App\Modules\Order\Application\DTO\OrderQuote;
use App\Modules\Order\Application\PriceOrderLines;
use App\Modules\Order\Domain\ValueObject\OrderTotals;
use App\Modules\Pricing\Application\Action\ApplyCoupon;

/** Prices a basket with a code. Reserves nothing and uses up nothing. */
final readonly class QuoteOrder
{
    public function __construct(
        private PriceOrderLines $priceLines,
        private ApplyCoupon $coupons,
    ) {}

    /** @param  list<CreateOrderLineInput>  $items */
    public function handle(string $storeId, array $items, string $couponCode): OrderQuote
    {
        $lines = $this->priceLines->handle($storeId, $items)->lines;
        $coupon = $this->coupons->quote($storeId, $couponCode, OrderTotals::fromLines($lines)->subtotal);

        return new OrderQuote($coupon, OrderTotals::fromLines($lines, $coupon->discount));
    }
}
