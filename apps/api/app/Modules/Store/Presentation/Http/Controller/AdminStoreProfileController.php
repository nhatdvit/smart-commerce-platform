<?php

declare(strict_types=1);

namespace App\Modules\Store\Presentation\Http\Controller;

use App\Modules\Store\Application\Action\UpdateStoreProfile;
use App\Modules\Store\Application\StoreContext;
use App\Modules\Store\Presentation\Http\Request\UpdateStoreProfileRequest;
use App\Modules\Store\Presentation\Http\Resource\StoreProfileResource;
use App\Shared\Presentation\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/**
 * The shop's own contact details, as its owner configures them.
 *
 * No `{store}` in the path: the store comes from `store.resolve`, the same
 * way every admin screen but the two payment-settings endpoints gets it (see
 * {@see AdminStoreContextController}'s note on why those two are different).
 * There is nothing here that a different store's id could usefully name, so
 * there is no object to authorize beyond the store this session is already
 * scoped to - which `store.can` has checked by the time either method runs.
 *
 * The two methods carry DIFFERENT permissions on purpose:
 *
 *   - reading is `store.read`, which every staff role holds, because this is
 *     the same data `GET /store` hands to anyone who opens the storefront.
 *     Gating the read harder than the public endpoint would protect nothing.
 *   - writing is `store.update`, which the seeder gives SUPER_ADMIN and
 *     STORE_OWNER only. Deciding which Zalo account is the shop's is the
 *     owner's call, not a day-to-day operational one.
 */
final class AdminStoreProfileController extends Controller
{
    public function show(StoreContext $storeContext): JsonResponse
    {
        return (new StoreProfileResource($storeContext->require(), withTimestamp: true))->response();
    }

    public function update(
        UpdateStoreProfileRequest $request,
        StoreContext $storeContext,
        UpdateStoreProfile $updateStoreProfile,
    ): JsonResponse {
        $store = $updateStoreProfile->handle($storeContext->require(), $request->toInput());

        return (new StoreProfileResource($store, withTimestamp: true))->response();
    }
}
