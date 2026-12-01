<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Presentation\Http\Controller;

use App\Modules\Inventory\Application\Action\CreatePurchaseReceipt;
use App\Modules\Inventory\Application\Action\PostPurchaseReceipt;
use App\Modules\Inventory\Domain\Contract\PurchaseReceiptRepository;
use App\Modules\Inventory\Presentation\Http\Request\ListPurchaseReceiptsRequest;
use App\Modules\Inventory\Presentation\Http\Request\SavePurchaseReceiptRequest;
use App\Modules\Inventory\Presentation\Http\Resource\PurchaseReceiptResource;
use App\Modules\Store\Application\StoreContext;
use App\Shared\Domain\Exception\BusinessRuleViolation;
use App\Shared\Presentation\Http\Controllers\Controller;
use App\Shared\Presentation\Http\ErrorCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

/**
 * Goods receiving.
 *
 * Authorization is the route's job here rather than a Policy's: a receipt
 * has no per-object rule beyond belonging to this store, and the repository
 * answers that by scoping every read. `store.can:` on the route plus
 * store-scoped reads is the same two-condition check a Policy would make.
 */
final class AdminPurchaseReceiptController extends Controller
{
    public function __construct(private readonly PurchaseReceiptRepository $receipts) {}

    public function index(ListPurchaseReceiptsRequest $request, StoreContext $storeContext): JsonResponse
    {
        $page = $this->receipts->paginate(
            $storeContext->require()->id,
            $request->statuses(),
            $request->cursor(),
            $request->limit(),
        );

        return new JsonResponse([
            'items' => PurchaseReceiptResource::collection($page['items'])->resolve(),
            'next_cursor' => $page['next_cursor'],
            'has_more' => $page['has_more'],
        ]);
    }

    public function show(string $receipt, StoreContext $storeContext): JsonResponse
    {
        $found = $this->receipts->findInStore($storeContext->require()->id, $receipt);

        if ($found === null) {
            throw new BusinessRuleViolation(ErrorCode::ResourceNotFound, 'Purchase receipt not found');
        }

        return (new PurchaseReceiptResource($found))->response();
    }

    /** Records a delivery as a DRAFT. Moves no stock; posting does that. */
    public function store(
        SavePurchaseReceiptRequest $request,
        StoreContext $storeContext,
        CreatePurchaseReceipt $createReceipt,
    ): JsonResponse {
        $receipt = $createReceipt->handle($storeContext->require()->id, $request->toInput());

        return (new PurchaseReceiptResource($receipt))->response()->setStatusCode(201);
    }

    /**
     * Commits a draft: stock moves, costs change.
     *
     * Idempotent at the route, because this is the one write here that money
     * depends on - a retried request must replay its first outcome rather
     * than count a delivery twice. The row lock inside the action covers two
     * different requests racing; the idempotency key covers the same request
     * arriving twice.
     */
    public function post(
        string $receipt,
        StoreContext $storeContext,
        PostPurchaseReceipt $postReceipt,
    ): JsonResponse {
        $actorId = (string) Auth::id();

        return (new PurchaseReceiptResource(
            $postReceipt->handle($storeContext->require()->id, $receipt, $actorId),
        ))->response();
    }
}
