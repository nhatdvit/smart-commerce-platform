<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Presentation\Http\Controller;

use App\Modules\Catalog\Application\Action\CreateProduct;
use App\Modules\Catalog\Application\Action\UpdateProduct;
use App\Modules\Catalog\Application\Contract\ProvidesProductModifiers;
use App\Modules\Catalog\Domain\Contract\ProductRepository;
use App\Modules\Catalog\Domain\Entity\Product;
use App\Modules\Catalog\Presentation\Http\Request\ListProductsRequest;
use App\Modules\Catalog\Presentation\Http\Request\SaveProductRequest;
use App\Modules\Catalog\Presentation\Http\Resource\ProductResource;
use App\Modules\Store\Application\StoreContext;
use App\Shared\Domain\Exception\BusinessRuleViolation;
use App\Shared\Presentation\Http\Controllers\Controller;
use App\Shared\Presentation\Http\ErrorCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Admin catalog endpoints.
 *
 * Thin by design (CLAUDE.md section 3): authorize, hand the validated input to
 * a use case, shape the answer with a Resource. No business rule and no query
 * chain lives here.
 *
 * The store comes from StoreContext, which the `store.resolve` middleware fills
 * from the route or the host - never from a query parameter a caller controls.
 */
final class AdminProductController extends Controller
{
    /**
     * Only stateless collaborators are injected here.
     *
     * StoreContext is deliberately NOT a constructor dependency: it is scoped
     * to one request, while Laravel memoises the controller instance on the
     * Route object, which outlives a request in any long-lived process - a
     * test suite today, Octane tomorrow. The context would then be the one
     * resolved for an earlier request, and this controller would act on the
     * wrong store. It arrives as a method argument instead, which the
     * dispatcher resolves per call.
     */
    public function __construct(
        private readonly ProductRepository $products,
        private readonly ProvidesProductModifiers $modifiers,
    ) {}

    /** Master-data products, including drafts and archived ones. */
    public function index(ListProductsRequest $request, StoreContext $storeContext): JsonResponse
    {
        Gate::authorize('viewAny', Product::class);

        $page = $this->products->paginate(
            $storeContext->require()->id,
            $request->statuses(),
            $request->search(),
            $request->cursor(),
            $request->limit(),
        );

        $canSeeCost = Gate::allows('viewCost', Product::class);
        $modifiers = $this->modifierGroupsFor($storeContext->require()->id, $page['items']);

        return new JsonResponse([
            // Mapped rather than `collection()` because the cost figure is
            // gated per viewer, and a resource collection has no way to pass
            // that decision down to each item.
            'items' => array_map(
                static fn (Product $product): array => (new ProductResource(
                    $product,
                    $canSeeCost,
                    $modifiers[$product->id ?? ''] ?? [],
                ))->resolve(),
                $page['items'],
            ),
            'next_cursor' => $page['next_cursor'],
            'has_more' => $page['has_more'],
        ]);
    }

    public function store(
        SaveProductRequest $request,
        StoreContext $storeContext,
        CreateProduct $createProduct,
    ): JsonResponse {
        Gate::authorize('create', Product::class);

        $storeId = $storeContext->require()->id;
        $product = $createProduct->handle($storeId, $request->toInput());

        return (new ProductResource(
            $product,
            Gate::allows('viewCost', Product::class),
            $this->modifierGroupsFor($storeId, [$product])[$product->id ?? ''] ?? [],
        ))
            ->response()
            ->setStatusCode(201);
    }

    public function update(
        SaveProductRequest $request,
        string $product,
        StoreContext $storeContext,
        UpdateProduct $updateProduct,
    ): JsonResponse {
        $storeId = $storeContext->require()->id;
        $existing = $this->products->findInStore($storeId, $product);

        if ($existing === null) {
            // A product of another store reads as missing, not as forbidden:
            // the response must not reveal that the id exists somewhere else
            // (CLAUDE.md section 8).
            throw new BusinessRuleViolation(ErrorCode::ResourceNotFound, 'Product not found');
        }

        Gate::authorize('update', $existing);

        $updated = $updateProduct->handle($storeId, $product, $request->toInput());

        return (new ProductResource(
            $updated,
            Gate::allows('viewCost', Product::class),
            $this->modifierGroupsFor($storeId, [$updated])[$updated->id ?? ''] ?? [],
        ))->response();
    }

    /**
     * The modifier groups for a page of products, in one call.
     *
     * Through the exported read model rather than by joining
     * `product_modifier_groups` here: the resource renders what a dish asks,
     * and only Catalog's own infrastructure is allowed to know how that is
     * stored (CLAUDE.md section 3). One query for the page, not one per row.
     *
     * @param  list<Product>  $products
     * @return array<string, list<\App\Modules\Catalog\Application\DTO\ModifierGroupSnapshot>>
     */
    private function modifierGroupsFor(string $storeId, array $products): array
    {
        $ids = [];

        foreach ($products as $product) {
            if ($product->id !== null) {
                $ids[] = $product->id;
            }
        }

        return $this->modifiers->forStore($storeId, $ids);
    }
}
