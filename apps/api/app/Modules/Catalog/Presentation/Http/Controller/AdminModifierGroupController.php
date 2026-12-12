<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Presentation\Http\Controller;

use App\Modules\Catalog\Application\Action\CreateModifierGroup;
use App\Modules\Catalog\Application\Action\UpdateModifierGroup;
use App\Modules\Catalog\Domain\Contract\ModifierGroupRepository;
use App\Modules\Catalog\Domain\Entity\ModifierGroup;
use App\Modules\Catalog\Domain\Enum\CatalogStatus;
use App\Modules\Catalog\Presentation\Http\Request\SaveModifierGroupRequest;
use App\Modules\Catalog\Presentation\Http\Resource\ModifierGroupResource;
use App\Modules\Store\Application\StoreContext;
use App\Shared\Domain\Exception\BusinessRuleViolation;
use App\Shared\Presentation\Http\Controllers\Controller;
use App\Shared\Presentation\Http\ErrorCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Admin endpoints for modifier groups ("topping").
 *
 * Thin by design (CLAUDE.md section 3): authorize, hand the validated input
 * to a use case, shape the answer with a Resource.
 *
 * The store comes from StoreContext, which the `store.resolve` middleware
 * fills from the route or the host - never from a query parameter a caller
 * controls. StoreContext is a method argument rather than a constructor
 * dependency for the reason {@see AdminProductController} sets out: the
 * controller instance outlives a request, the context must not.
 */
final class AdminModifierGroupController extends Controller
{
    public function __construct(private readonly ModifierGroupRepository $groups) {}

    /**
     * Every group in the store, drafts and archived ones included.
     *
     * Not paginated, and the repository says why: a shop configures a
     * handful of these, and the product form needs all of them at once to
     * offer them as checkboxes.
     */
    public function index(Request $request, StoreContext $storeContext): JsonResponse
    {
        Gate::authorize('viewAny', ModifierGroup::class);

        $status = $request->query('status');
        $statuses = is_string($status) && $status !== ''
            ? array_values(array_filter(array_map(
                static fn (string $value): ?CatalogStatus => CatalogStatus::tryFrom(trim($value)),
                explode(',', $status),
            )))
            : [];

        $canSeeCost = Gate::allows('viewCost', ModifierGroup::class);

        return new JsonResponse([
            // Mapped rather than `collection()` because the cost figure is
            // gated per viewer, and a resource collection has no way to pass
            // that decision down to each item.
            'items' => array_map(
                static fn (ModifierGroup $group): array => (new ModifierGroupResource($group, $canSeeCost))->resolve(),
                $this->groups->allInStore($storeContext->require()->id, $statuses),
            ),
        ]);
    }

    public function store(
        SaveModifierGroupRequest $request,
        StoreContext $storeContext,
        CreateModifierGroup $createModifierGroup,
    ): JsonResponse {
        Gate::authorize('create', ModifierGroup::class);

        $group = $createModifierGroup->handle($storeContext->require()->id, $request->toInput());

        return (new ModifierGroupResource($group, Gate::allows('viewCost', ModifierGroup::class)))
            ->response()
            ->setStatusCode(201);
    }

    public function update(
        SaveModifierGroupRequest $request,
        string $modifierGroup,
        StoreContext $storeContext,
        UpdateModifierGroup $updateModifierGroup,
    ): JsonResponse {
        $storeId = $storeContext->require()->id;
        $existing = $this->groups->findInStore($storeId, $modifierGroup);

        if ($existing === null) {
            // A group of another store reads as missing, not as forbidden:
            // the response must not reveal that the id exists somewhere else
            // (CLAUDE.md section 8).
            throw new BusinessRuleViolation(ErrorCode::ResourceNotFound, 'Modifier group not found');
        }

        Gate::authorize('update', $existing);

        return (new ModifierGroupResource(
            $updateModifierGroup->handle($storeId, $modifierGroup, $request->toInput()),
            Gate::allows('viewCost', ModifierGroup::class),
        ))->response();
    }
}
