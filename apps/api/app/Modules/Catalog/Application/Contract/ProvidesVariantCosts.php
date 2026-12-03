<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Application\Contract;

use App\Shared\Domain\ValueObject\Money;

/**
 * What the shop's own variants cost it, for the modules allowed to ask.
 *
 * A SECOND exported read model rather than another field on `VariantSnapshot`,
 * and the separation is the point. `VariantSnapshot` is what the Menu module
 * renders a storefront from, and a cost price has no business travelling on
 * the same object as the data a customer sees: one careless `jsonSerialize`
 * and the shop's margins are public. Only checkout (to snapshot the cost onto
 * an order line) and Reporting (to value lines sold before costs were
 * recorded) depend on this.
 */
interface ProvidesVariantCosts
{
    /**
     * Current cost per unit for the given variants of one store.
     *
     * Keyed by variant id. A variant that does not exist, belongs to another
     * store, or has no recorded cost is simply ABSENT - never present with a
     * zero, which downstream would read as a hundred per cent margin.
     *
     * @param  list<string>  $variantIds
     * @return array<string, Money>
     */
    public function forStore(string $storeId, array $variantIds): array;
}
