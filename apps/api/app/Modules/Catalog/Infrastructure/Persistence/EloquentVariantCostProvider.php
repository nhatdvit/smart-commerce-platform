<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Infrastructure\Persistence;

use App\Modules\Catalog\Application\Contract\ProvidesVariantCosts;
use App\Modules\Catalog\Infrastructure\Persistence\Model\ProductVariant as VariantModel;
use App\Shared\Domain\ValueObject\Money;

/**
 * Serves Catalog's cost read model to checkout and reporting.
 *
 * One query for a whole order's lines rather than one per line, and only the
 * two columns the caller may have - no product, no price, no status.
 */
final class EloquentVariantCostProvider implements ProvidesVariantCosts
{
    /**
     * @param  list<string>  $variantIds
     * @return array<string, Money>
     */
    public function forStore(string $storeId, array $variantIds): array
    {
        if ($variantIds === []) {
            return [];
        }

        $rows = VariantModel::query()
            ->where('store_id', $storeId)
            ->whereIn('id', array_values(array_unique($variantIds)))
            // Absent beats present-and-null: a caller that cannot tell "no
            // cost recorded" from "costs nothing" will report the second.
            ->whereNotNull('cost_price_amount')
            ->get(['id', 'cost_price_amount']);

        $costs = [];

        foreach ($rows as $row) {
            if ($row->cost_price_amount === null) {
                continue;
            }

            $costs[$row->id] = Money::vnd($row->cost_price_amount);
        }

        return $costs;
    }
}
