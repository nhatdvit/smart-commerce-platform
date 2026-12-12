<?php

declare(strict_types=1);

namespace App\Modules\Finance\Presentation\Http\Controller;

use App\Modules\Finance\Application\Action\DeleteExpense;
use App\Modules\Finance\Application\Action\SaveExpense;
use App\Modules\Finance\Application\Action\SaveExpenseCategory;
use App\Modules\Finance\Domain\Contract\ExpenseCategoryRepository;
use App\Modules\Finance\Domain\Contract\ExpenseRepository;
use App\Modules\Finance\Domain\Entity\Expense;
use App\Modules\Finance\Presentation\Http\Request\ListExpensesRequest;
use App\Modules\Finance\Presentation\Http\Request\SaveExpenseCategoryRequest;
use App\Modules\Finance\Presentation\Http\Request\SaveExpenseRequest;
use App\Modules\Finance\Presentation\Http\Resource\ExpenseCategoryResource;
use App\Modules\Finance\Presentation\Http\Resource\ExpenseResource;
use App\Modules\Store\Application\StoreContext;
use App\Shared\Domain\Exception\BusinessRuleViolation;
use App\Shared\Presentation\Http\Controllers\Controller;
use App\Shared\Presentation\Http\ErrorCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * The shop's spending book, and the headings it is filed under.
 *
 * Thin by design (CLAUDE.md section 3): authorize, hand the validated input to
 * a use case, shape the answer with a Resource. The store comes from
 * StoreContext, never from the payload.
 *
 * Categories live on this controller rather than one of their own because they
 * exist only to serve this form; splitting them would mean two controllers,
 * two policies and two route groups for one screen.
 */
final class AdminExpenseController extends Controller
{
    public function __construct(
        private readonly ExpenseRepository $expenses,
        private readonly ExpenseCategoryRepository $categories,
    ) {}

    public function index(ListExpensesRequest $request, StoreContext $storeContext): JsonResponse
    {
        Gate::authorize('viewAny', Expense::class);

        $page = $this->expenses->paginate(
            $storeContext->require()->id,
            $request->from(),
            $request->to(),
            $request->categoryIds(),
            $request->search(),
            $request->cursor(),
            $request->limit(),
        );

        return new JsonResponse([
            'items' => ExpenseResource::collection($page['items'])->resolve(),
            'next_cursor' => $page['next_cursor'],
            'has_more' => $page['has_more'],
        ]);
    }

    public function store(
        SaveExpenseRequest $request,
        StoreContext $storeContext,
        SaveExpense $saveExpense,
    ): JsonResponse {
        Gate::authorize('create', Expense::class);

        $expense = $saveExpense->handle(
            $storeContext->require()->id,
            $request->toInput(),
            null,
            $this->actorId($request),
        );

        return (new ExpenseResource($expense))->response()->setStatusCode(201);
    }

    public function update(
        SaveExpenseRequest $request,
        string $expense,
        StoreContext $storeContext,
        SaveExpense $saveExpense,
    ): JsonResponse {
        $storeId = $storeContext->require()->id;
        $existing = $this->expenses->findInStore($storeId, $expense);

        if ($existing === null) {
            // Another store's expense reads as missing: confirming the id
            // exists elsewhere would be an enumeration oracle (section 8).
            throw new BusinessRuleViolation(ErrorCode::ResourceNotFound, 'Expense not found');
        }

        Gate::authorize('update', $existing);

        return (new ExpenseResource(
            $saveExpense->handle($storeId, $request->toInput(), $expense),
        ))->response();
    }

    public function destroy(
        Request $request,
        string $expense,
        StoreContext $storeContext,
        DeleteExpense $deleteExpense,
    ): JsonResponse {
        $storeId = $storeContext->require()->id;
        $existing = $this->expenses->findInStore($storeId, $expense);

        if ($existing === null) {
            throw new BusinessRuleViolation(ErrorCode::ResourceNotFound, 'Expense not found');
        }

        Gate::authorize('delete', $existing);

        $deleteExpense->handle($storeId, $expense);

        return new JsonResponse(null, 204);
    }

    /**
     * Every spending heading this store uses.
     *
     * Neither paginated nor filtered: a shop has a handful of these and the
     * expense form needs all of them at once. Archived ones are included so a
     * list can still label an expense filed under one before it was retired.
     */
    public function categories(StoreContext $storeContext): JsonResponse
    {
        Gate::authorize('viewAny', Expense::class);

        return new JsonResponse([
            'items' => ExpenseCategoryResource::collection(
                $this->categories->forStore($storeContext->require()->id),
            )->resolve(),
        ]);
    }

    public function storeCategory(
        SaveExpenseCategoryRequest $request,
        StoreContext $storeContext,
        SaveExpenseCategory $saveCategory,
    ): JsonResponse {
        Gate::authorize('create', Expense::class);

        $category = $saveCategory->handle($storeContext->require()->id, $request->toInput());

        return (new ExpenseCategoryResource($category))->response()->setStatusCode(201);
    }

    public function updateCategory(
        SaveExpenseCategoryRequest $request,
        string $category,
        StoreContext $storeContext,
        SaveExpenseCategory $saveCategory,
    ): JsonResponse {
        Gate::authorize('create', Expense::class);

        $storeId = $storeContext->require()->id;

        if ($this->categories->findInStore($storeId, $category) === null) {
            throw new BusinessRuleViolation(ErrorCode::ResourceNotFound, 'Expense category not found');
        }

        return (new ExpenseCategoryResource(
            $saveCategory->handle($storeId, $request->toInput(), $category),
        ))->response();
    }

    /** Who booked this expense, kept on the row and in the audit trail. */
    private function actorId(Request $request): ?string
    {
        $id = $request->user()?->getAuthIdentifier();

        return is_string($id) ? $id : null;
    }
}
