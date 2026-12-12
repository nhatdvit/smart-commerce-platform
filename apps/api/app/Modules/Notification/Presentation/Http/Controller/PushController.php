<?php

declare(strict_types=1);

namespace App\Modules\Notification\Presentation\Http\Controller;

use App\Modules\Notification\Application\Action\RegisterPushDevice;
use App\Modules\Notification\Domain\Contract\PushSender;
use App\Modules\Notification\Domain\Contract\PushSubscriptionRepository;
use App\Modules\Notification\Presentation\Http\Request\ForgetPushDeviceRequest;
use App\Modules\Notification\Presentation\Http\Request\PushSubscriptionRequest;
use App\Modules\Store\Application\StoreContext;
use App\Shared\Presentation\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

final class PushController extends Controller
{
    /** What a browser needs before it can subscribe. The public key is public. */
    public function config(PushSender $sender): JsonResponse
    {
        return new JsonResponse([
            'enabled' => $sender->isConfigured(),
            'public_key' => $sender->isConfigured() ? (string) config('webpush.public_key') : null,
        ]);
    }

    public function storeStaff(
        PushSubscriptionRequest $request,
        StoreContext $storeContext,
        RegisterPushDevice $register,
    ): Response {
        $register->forStaff(
            $storeContext->require()->id,
            (string) $request->user()?->getAuthIdentifier(),
            $request->endpoint(),
            $request->publicKey(),
            $request->authToken(),
        );

        return new Response(status: 204);
    }

    /**
     * Turning notifications off. The endpoint is a long unguessable address
     * known only to the device and this server, so presenting it is enough.
     */
    public function forget(ForgetPushDeviceRequest $request, PushSubscriptionRepository $subscriptions): Response
    {
        $subscriptions->forget($request->endpoint());

        return new Response(status: 204);
    }
}
