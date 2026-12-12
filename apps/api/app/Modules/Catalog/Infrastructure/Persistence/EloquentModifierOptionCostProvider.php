<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Infrastructure\Persistence;

use App\Modules\Catalog\Application\Contract\ProvidesModifierOptionCosts;
use App\Modules\Catalog\Infrastructure\Persistence\Model\ModifierOption as OptionModel;
use App\Shared\Domain\ValueObject\Money;

/**
 * Serves what the shop's own modifier options cost it.
 *
 * The companion to {@see EloquentVariantCostProvider}: one query for a whole
 * basket, and an option with no recorded cost is ABSENT from the result
 * rather than present with a zero.
 */
final class EloquentModifierOptionCostProvider implements ProvidesModifierOptionCosts
{
    public function forStore(string $storeId, array $optionIds): array
    {
        if ($optionIds === []) {
            return [];
        }

        $rows = OptionModel::query()
            ->where('store_id', $storeId)
            ->whereIn('id', array_values(array_unique($optionIds)))
            ->whereNotNull('cost_price_amount')
            ->get(['id', 'cost_price_amount']);

        $costs = [];

        foreach ($rows as $row) {
            $amount = $row->cost_price_amount;

            if ($amount === null) {
                continue;
            }

            $costs[$row->id] = Money::vnd($amount);
        }

        return $costs;
    }
}
