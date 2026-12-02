<?php

declare(strict_types=1);

namespace App\Modules\Order\Presentation\Http\Controller;

use App\Modules\Order\Application\Action\QuoteOrder;
use App\Modules\Order\Presentation\Http\Request\QuoteOrderRequest;
use App\Modules\Store\Application\StoreContext;
use App\Shared\Presentation\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/** What a basket would cost with a discount code. Public, like checkout itself. */
final class OrderQuoteController extends Controller
{
    public function store(QuoteOrderRequest $request, StoreContext $storeContext, QuoteOrder $quoteOrder): JsonResponse
    {
        $quote = $quoteOrder->handle($storeContext->require()->id, $request->lines(), $request->couponCode());

        return new JsonResponse([
            'coupon' => [
                'code' => $quote->coupon->code,
                'description' => $quote->coupon->description,
            ],
            'totals' => [
                'subtotal' => $quote->totals->subtotal->jsonSerialize(),
                'discount' => $quote->totals->discount->jsonSerialize(),
                'total' => $quote->totals->total->jsonSerialize(),
            ],
        ]);
    }
}
