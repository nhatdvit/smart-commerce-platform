<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Presentation\Http\Controller;

use App\Modules\Inventory\Application\Action\SaveIngredient;
use App\Modules\Inventory\Domain\Contract\IngredientRepository;
use App\Modules\Inventory\Domain\Contract\UnitRepository;
use App\Modules\Inventory\Domain\Entity\Ingredient;
use App\Modules\Inventory\Presentation\Http\Request\ListIngredientsRequest;
use App\Modules\Inventory\Presentation\Http\Request\SaveIngredientRequest;
use App\Modules\Inventory\Presentation\Http\Resource\IngredientResource;
use App\Modules\Inventory\Presentation\Http\Resource\UnitResource;
use App\Modules\Store\Application\StoreContext;
use App\Shared\Domain\Exception\BusinessRuleViolation;
use App\Shared\Presentation\Http\Controllers\Controller;
use App\Shared\Presentation\Http\ErrorCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Admin ingredient endpoints, plus the unit list the forms need.
 *
 * Thin by design (CLAUDE.md section 3): authorize, hand the validated input
 * to a use case, shape the answer with a Resource. The store comes from
 * StoreContext, never from the payload.
 */
final class AdminIngredientController extends Controller
{
    /**
     * Only stateless collaborators here; StoreContext is request-scoped while
     * Laravel memoises the controller on the Route object, so it arrives as a
     * method argument instead.
     */
    public function __construct(
        private readonly IngredientRepository $ingredients,
        private readonly UnitRepository $units,
    ) {}

    public function index(ListIngredientsRequest $request, StoreContext $storeContext): JsonResponse
    {
        Gate::authorize('viewAny', Ingredient::class);

        $page = $this->ingredients->paginate(
            $storeContext->require()->id,
            $request->statuses(),
            $request->search(),
            $request->cursor(),
            $request->limit(),
        );

        return new JsonResponse([
            'items' => IngredientResource::collection($page['items'])->resolve(),
            'next_cursor' => $page['next_cursor'],
            'has_more' => $page['has_more'],
        ]);
    }

    /**
     * Every unit of measure.
     *
     * Reference data and global, so it is neither paginated nor store-scoped:
     * there are a dozen of them and every ingredient form needs all of them
     * at once.
     */
    public function units(): JsonResponse
    {
        Gate::authorize('viewAny', Ingredient::class);

        return new JsonResponse([
            'items' => UnitResource::collection($this->units->all())->resolve(),
        ]);
    }

    public function store(
        SaveIngredientRequest $request,
        StoreContext $storeContext,
        SaveIngredient $saveIngredient,
    ): JsonResponse {
        Gate::authorize('create', Ingredient::class);

        $ingredient = $saveIngredient->handle($storeContext->require()->id, $request->toInput());

        return (new IngredientResource($ingredient))->response()->setStatusCode(201);
    }

    public function update(
        SaveIngredientRequest $request,
        string $ingredient,
        StoreContext $storeContext,
        SaveIngredient $saveIngredient,
    ): JsonResponse {
        $storeId = $storeContext->require()->id;
        $existing = $this->ingredients->findInStore($storeId, $ingredient);

        if ($existing === null) {
            // Another store's ingredient reads as missing: confirming the id
            // exists elsewhere would be an enumeration oracle (section 8).
            throw new BusinessRuleViolation(ErrorCode::ResourceNotFound, 'Ingredient not found');
        }

        Gate::authorize('update', $existing);

        return (new IngredientResource(
            $saveIngredient->handle($storeId, $request->toInput(), $ingredient),
        ))->response();
    }
}
