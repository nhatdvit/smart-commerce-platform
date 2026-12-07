<?php

declare(strict_types=1);

namespace App\Modules\Pricing\Presentation\Http\Controller;

use App\Modules\Pricing\Application\Action\ListPublicCoupons;
use App\Modules\Pricing\Presentation\Http\Resource\PublicCouponResource;
use App\Modules\Store\Application\StoreContext;
use App\Shared\Presentation\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/**
 * The discount codes this store advertises, for the storefront's offers tab.
 *
 * Public, like the menu and the payment methods: an advertised code is what a
 * shop puts on a sign, so this carries `store.resolve` alone - never
 * `auth:sanctum`. What makes that safe is the opposite default in the data: a
 * code is private until an operator deliberately publishes it, so nothing can
 * reach this list by accident.
 *
 * Listing a code is not applying one. The amount a code takes off a
 * particular basket is still `POST /orders/quote`, which prices it against
 * real line items, and the order transaction checks it once more with the
 * coupon row locked.
 */
final class PublicCouponController extends Controller
{
    public function index(StoreContext $storeContext, ListPublicCoupons $listPublicCoupons): JsonResponse
    {
        $coupons = $listPublicCoupons->handle($storeContext->require()->id);

        return new JsonResponse([
            'items' => PublicCouponResource::collection($coupons)->resolve(),
        ]);
    }
}
