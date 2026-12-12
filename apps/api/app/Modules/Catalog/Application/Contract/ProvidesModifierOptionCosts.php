<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Application\Contract;

use App\Shared\Domain\ValueObject\Money;

/**
 * What the shop's own modifier options cost it, for the modules allowed to ask.
 *
 * The companion to {@see ProvidesVariantCosts}, and separate from
 * {@see ProvidesProductModifiers} for exactly the reason stated there: a cost
 * price has no business travelling on the object a customer's screen is
 * rendered from.
 *
 * Checkout needs it so an order line's cost snapshot covers the toppings as
 * well as the dish. Without that, the moment a topping earns revenue every
 * margin on every line holding one is overstated - the warning
 * {@see \App\Modules\Order\Domain\Entity\OrderItem::lineProfit()} has carried
 * since the order migration.
 */
interface ProvidesModifierOptionCosts
{
    /**
     * Current cost per unit for the given options of one store.
     *
     * Keyed by option id. An option that does not exist, belongs to another
     * store, or has no recorded cost is simply ABSENT - never present with a
     * zero, which downstream would read as a hundred per cent margin.
     *
     * @param  list<string>  $optionIds
     * @return array<string, Money>
     */
    public function forStore(string $storeId, array $optionIds): array;
}
