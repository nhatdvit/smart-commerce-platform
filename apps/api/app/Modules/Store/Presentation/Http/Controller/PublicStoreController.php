<?php

declare(strict_types=1);

namespace App\Modules\Store\Presentation\Http\Controller;

use App\Modules\Store\Application\StoreContext;
use App\Modules\Store\Presentation\Http\Resource\StoreProfileResource;
use App\Shared\Presentation\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/**
 * This store's own details, for the storefront to show: name, phone, email,
 * address and the social accounts the shop is reached on.
 *
 * Public on purpose, carrying `store.resolve` alone and never `auth:sanctum`
 * - a shop's phone number and address are what it paints on its window. Same
 * reasoning, and the same middleware, as `GET /menus/today` and
 * `GET /payment-methods`.
 *
 * `GET /store` rather than the designed `GET /stores/{store}`: the storefront
 * never learns a store id. Which store it is looking at is decided by the
 * host (or the single-store default) and resolved by the middleware, exactly
 * as it is for today's menu - and CLAUDE.md section 8 is explicit that the
 * store context must not come from an untrusted parameter. `/stores/{store}`
 * stays in the design for a caller that does hold an id and also wants the
 * opening hours and closures this endpoint does not carry.
 */
final class PublicStoreController extends Controller
{
    public function show(StoreContext $storeContext): JsonResponse
    {
        return (new StoreProfileResource($storeContext->require()))->response();
    }
}
