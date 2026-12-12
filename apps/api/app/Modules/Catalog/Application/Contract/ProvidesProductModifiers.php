<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Application\Contract;

use App\Modules\Catalog\Application\DTO\ModifierGroupSnapshot;

/**
 * Which modifier groups a product carries, and the only way in from outside.
 *
 * A third exported read model beside {@see ProvidesVariantSnapshots} and
 * {@see ProvidesVariantCosts}, for the same reason: the Menu module renders
 * a storefront from it and the Order module prices a basket against it,
 * neither by reading `modifier_groups` or `product_modifier_groups`
 * (CLAUDE.md section 3).
 *
 * Customer-facing data only. What a topping costs the shop travels
 * separately, through {@see ProvidesModifierOptionCosts}.
 */
interface ProvidesProductModifiers
{
    /**
     * Listable groups for the given products of one store, keyed by product id.
     *
     * A product with no groups is absent from the result rather than present
     * with an empty list, which is the same shape the other two read models
     * use. Archived groups and archived options are left out entirely: they
     * are retired, and a menu must not offer them. An option that has merely
     * run out IS included, carrying `isSelectable: false`, because a
     * storefront has to show it greyed rather than pretend it never existed.
     *
     * Groups come in `sort_order`, and so do the options within them.
     *
     * @param  list<string>  $productIds
     * @return array<string, list<ModifierGroupSnapshot>>
     */
    public function forStore(string $storeId, array $productIds): array;
}
