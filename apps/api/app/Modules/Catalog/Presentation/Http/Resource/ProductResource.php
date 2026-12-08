<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Presentation\Http\Resource;

use App\Modules\Catalog\Application\DTO\ModifierGroupSnapshot;
use App\Modules\Catalog\Application\DTO\ModifierOptionSnapshot;
use App\Modules\Catalog\Domain\Entity\Product;
use App\Modules\Catalog\Domain\Entity\ProductVariant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The `Product` schema from the designed contract.
 *
 * Wraps the DOMAIN product, not an Eloquent row, so the response shape is
 * decided here and cannot drift with a column rename (CLAUDE.md section 16).
 *
 * `cost_price` is omitted entirely, not nulled, for a viewer without
 * `inventory.cost.read` - the same shape `StockBalanceResource` uses, and for
 * the same reason: a null would tell such a viewer that a figure exists and is
 * being withheld. Within the key, a null `cost_price` means something else
 * again and is deliberate: nobody has recorded what this variant costs.
 *
 * @property-read Product $resource
 */
final class ProductResource extends JsonResource
{
    /**
     * @param  list<ModifierGroupSnapshot>  $modifierGroups  the groups this
     *                                                       product asks, in attachment order, as Catalog's exported read
     *                                                       model reports them
     */
    public function __construct(
        mixed $resource,
        private readonly bool $canSeeCost = false,
        private readonly array $modifierGroups = [],
    ) {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $product = $this->resource;
        $canSeeCost = $this->canSeeCost;

        return [
            'id' => $product->id,
            'category_id' => $product->categoryId,
            'category' => $product->category === null ? null : [
                'id' => $product->category->id,
                'name' => $product->category->name,
                'slug' => $product->category->slug,
            ],
            'name' => $product->name,
            'slug' => $product->slug,
            'description' => $product->description,
            'status' => $product->status->value,
            'inventory_tracking' => $product->inventoryTracking,
            'image_url' => $product->imageUrl,
            'icon' => $product->icon,
            'attributes' => $product->attributes->toArray(),
            'variants' => array_map(
                static function (ProductVariant $variant) use ($canSeeCost): array {
                    $shape = [
                        'id' => $variant->id,
                        'sku' => $variant->sku,
                        'name' => $variant->name,
                        // Money is always an object with its currency, and the
                        // amount is a string: a JSON number cannot hold 64-bit dong
                        // safely in every client (CLAUDE.md section 6).
                        'base_price' => $variant->basePrice->jsonSerialize(),
                        'status' => $variant->status->value,
                    ];

                    if ($canSeeCost) {
                        // Null means unrecorded, never free.
                        $shape['cost_price'] = $variant->costPrice?->jsonSerialize();
                        $shape['unit_margin'] = $variant->unitMargin()?->jsonSerialize();
                    }

                    return $shape;
                },
                $product->variants,
            ),
            /*
             * The questions this dish asks, in the order it asks them.
             *
             * Only LIVE groups: an archived one is left out by the read
             * model even though its attachment row survives, so a form that
             * saves this product back detaches it. That is the intended
             * reading - a retired group is not a question anybody should
             * still be asked - and it is why archiving is how a group is
             * removed rather than deletion.
             *
             * No cost figures here whatever the viewer may see: this comes
             * from the customer-facing read model, and the admin modifier
             * screen is where a topping's cost is read and written.
             */
            'modifier_groups' => array_map(
                static fn (ModifierGroupSnapshot $group): array => [
                    'id' => $group->groupId,
                    'name' => $group->name,
                    'help_text' => $group->helpText,
                    'min_select' => $group->minSelect,
                    'max_select' => $group->maxSelect,
                    'required' => $group->isRequired(),
                    'sort_order' => $group->sortOrder,
                    'options' => array_map(
                        static fn (ModifierOptionSnapshot $option): array => [
                            'id' => $option->optionId,
                            'name' => $option->name,
                            'price_delta' => $option->priceDelta->jsonSerialize(),
                            'is_available' => $option->isSelectable,
                            'sort_order' => $option->sortOrder,
                        ],
                        $group->options,
                    ),
                ],
                $this->modifierGroups,
            ),
        ];
    }
}
