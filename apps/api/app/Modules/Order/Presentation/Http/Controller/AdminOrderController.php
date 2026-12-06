<?php

declare(strict_types=1);

namespace App\Modules\Order\Presentation\Http\Controller;

use App\Modules\Order\Application\Action\TransitionOrder;
use App\Modules\Order\Application\ComposeOrderView;
use App\Modules\Order\Domain\Contract\OrderRepository;
use App\Modules\Order\Domain\Entity\Order;
use App\Modules\Order\Presentation\Http\Request\BulkTransitionOrdersRequest;
use App\Modules\Order\Presentation\Http\Request\ListOrdersRequest;
use App\Modules\Order\Presentation\Http\Request\TransitionOrderRequest;
use App\Modules\Order\Presentation\Http\Resource\OrderResource;
use App\Modules\Order\Presentation\Http\Resource\OrderSummaryResource;
use App\Modules\Store\Application\StoreContext;
use App\Shared\Domain\Exception\BusinessRuleViolation;
use App\Shared\Presentation\Http\Controllers\Controller;
use App\Shared\Presentation\Http\ErrorCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Admin order endpoints: the operations queue.
 *
 * Thin by design (CLAUDE.md section 3): authorize, hand the validated input to
 * a use case, shape the answer with a Resource. The state machine is in the
 * domain and the transaction is in the action; neither belongs here.
 *
 * The store always comes from StoreContext, which the `store.resolve`
 * middleware fills from the route or the host - never from a query parameter a
 * caller controls (section 8).
 */
final class AdminOrderController extends Controller
{
    /**
     * Only stateless collaborators are injected here.
     *
     * StoreContext is scoped to one request while Laravel memoises the
     * controller on the Route object, which outlives a request in a long-lived
     * process. Taking it as a method argument keeps the store this request
     * resolved from leaking into the next one.
     */
    public function __construct(
        private readonly OrderRepository $orders,
        private readonly ComposeOrderView $view,
    ) {}

    /**
     * A page of this store's orders, oldest first by default.
     *
     * `status_counts` comes along because the screen that reads this is a work
     * queue: "how many orders are waiting" has to be the real number, not the
     * number that happens to be on the first page. Open statuses only, which
     * is what the partial index covers and what a queue is about.
     *
     * `PENDING_PAYMENT` is one of those counts and needs no companion number:
     * every order waiting on a transfer is a new order the counter has to
     * accept or refuse, whether or not its money has arrived (CLAUDE.md
     * section 6, "Order confirmation never waits on payment").
     */
    public function index(ListOrdersRequest $request, StoreContext $storeContext): JsonResponse
    {
        Gate::authorize('viewAny', Order::class);

        $storeId = $storeContext->require()->id;
        $page = $this->orders->paginate($storeId, $request->toCriteria());

        return new JsonResponse([
            'items' => OrderSummaryResource::collection(
                $this->view->forOrders($storeId, $page['items']),
            )->resolve(),
            'next_cursor' => $page['next_cursor'],
            'has_more' => $page['has_more'],
            'status_counts' => $this->orders->openStatusCounts($storeId),
        ]);
    }

    public function show(string $order, StoreContext $storeContext): JsonResponse
    {
        $storeId = $storeContext->require()->id;
        $found = $this->orders->findInStore($storeId, $order);

        if ($found === null) {
            // An order of another store reads as missing: confirming that the
            // id exists elsewhere would be an enumeration oracle (section 8).
            throw new BusinessRuleViolation(ErrorCode::ResourceNotFound, 'Order not found');
        }

        Gate::authorize('view', $found);

        return (new OrderResource($this->view->forOrder($storeId, $found)))->response();
    }

    public function transition(
        TransitionOrderRequest $request,
        string $order,
        StoreContext $storeContext,
        TransitionOrder $transitionOrder,
    ): JsonResponse {
        $storeId = $storeContext->require()->id;
        $existing = $this->orders->findInStore($storeId, $order);

        if ($existing === null) {
            throw new BusinessRuleViolation(ErrorCode::ResourceNotFound, 'Order not found');
        }

        $to = $request->toStatus();

        // The object check, and the one that decides whether a cook may make
        // this particular move. The action then re-reads the order under a row
        // lock, so the status it validates against is the committed one.
        Gate::authorize('transition', [$existing, $to]);

        $updated = $transitionOrder->handle(
            $storeId,
            $order,
            $to,
            $request->reason(),
            $this->actorId($request),
        );

        return (new OrderResource($this->view->forOrder($storeId, $updated)))->response();
    }

    /**
     * Moves a batch of orders to the same status, and reports on each one.
     *
     * This exists because of the write rate limit, not to save typing: a
     * counter confirming the morning's twenty orders one request at a time
     * would be refused after the first twenty writes of the minute
     * (`commerce-write`, AppServiceProvider). One request, one write against
     * that limit, twenty answers.
     *
     * Each order still moves in its own transaction, under its own row lock,
     * through the same use case the single-order endpoint calls: there is no
     * batch state machine and no batch shortcut past the rules. What a batch
     * changes is only the reporting - an order that has moved on since the
     * screen was drawn, or one this role may not move, comes back in `failed`
     * with the reason, while the rest of the batch still happens. Failing all
     * twenty because the nineteenth was already confirmed would be the
     * unhelpful answer, and rolling the other nineteen back would undo work
     * the operator asked for and the kitchen may already have started.
     *
     * The response is deliberately not a list of full orders: the screen
     * re-reads its page afterwards anyway, and a batch of fifty order
     * resources is a payload nobody looks at.
     */
    public function bulkTransition(
        BulkTransitionOrdersRequest $request,
        StoreContext $storeContext,
        TransitionOrder $transitionOrder,
    ): JsonResponse {
        $storeId = $storeContext->require()->id;
        $to = $request->toStatus();
        $reason = $request->reason();
        $actorId = $this->actorId($request);

        /** @var list<array{id: string, order_code: string, status: string}> $moved */
        $moved = [];
        /** @var list<array{id: string, order_code: string|null, code: string, message: string}> $failed */
        $failed = [];

        foreach ($request->orderIds() as $orderId) {
            $existing = $this->orders->findInStore($storeId, $orderId);

            if ($existing === null) {
                // An order of another store reads as missing here too: a batch
                // must not become an enumeration oracle (CLAUDE.md section 8).
                $failed[] = [
                    'id' => $orderId,
                    'order_code' => null,
                    'code' => ErrorCode::ResourceNotFound->value,
                    'message' => 'Không tìm thấy đơn hàng.',
                ];

                continue;
            }

            // Per order, exactly as the single-order endpoint does it - a cook
            // may move some of a mixed batch and not the rest.
            if (Gate::denies('transition', [$existing, $to])) {
                $failed[] = [
                    'id' => $orderId,
                    'order_code' => $existing->code,
                    'code' => ErrorCode::Forbidden->value,
                    'message' => 'Bạn không có quyền chuyển đơn này sang trạng thái đó.',
                ];

                continue;
            }

            try {
                $updated = $transitionOrder->handle($storeId, $orderId, $to, $reason, $actorId);

                $moved[] = [
                    'id' => $orderId,
                    'order_code' => $updated->code,
                    'status' => $updated->status->value,
                ];
            } catch (BusinessRuleViolation $violation) {
                // The rule that refused this one order. Caught rather than
                // rendered, because the other orders in the batch may well
                // have moved and the operator needs to be told which.
                $failed[] = [
                    'id' => $orderId,
                    'order_code' => $existing->code,
                    'code' => $violation->errorCode->value,
                    'message' => $this->refusalMessage($violation),
                ];
            }
        }

        return new JsonResponse([
            'moved' => $moved,
            'failed' => $failed,
            'status_counts' => $this->orders->openStatusCounts($storeId),
        ]);
    }

    /**
     * What to show the operator about one refused order.
     *
     * The Vietnamese field message where the rule wrote one - it is the
     * sentence meant for a person - and the rule's own message otherwise.
     */
    private function refusalMessage(BusinessRuleViolation $violation): string
    {
        return $violation->details[0]['message'] ?? $violation->getMessage();
    }

    /** The signed-in staff member, for the status history and the audit trail. */
    private function actorId(Request $request): ?string
    {
        $id = $request->user()?->getAuthIdentifier();

        return is_string($id) ? $id : null;
    }
}
