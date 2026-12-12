<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Presentation\Http\Resource;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * What is on the shelf for one ingredient.
 *
 * Money is omitted entirely, not nulled, when the viewer lacks
 * `inventory.cost.read`: a null would tell a kitchen account that a figure
 * exists and is being withheld, and the admin client would have to decide
 * what to render for it. An absent key is the honest shape for "this is not
 * yours to see".
 *
 * @property-read array{
 *     ingredient_id: string,
 *     ingredient_name: string,
 *     ingredient_code: string,
 *     base_unit_code: string,
 *     quantity: string,
 *     value_amount: int,
 *     average_unit_cost: string,
 *     min_stock: string|null,
 *     is_low: bool
 * } $resource
 */
final class StockBalanceResource extends JsonResource
{
    public function __construct(mixed $resource, private readonly bool $canSeeCost)
    {
        parent::__construct($resource);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $row = $this->resource;

        $shape = [
            'ingredient_id' => $row['ingredient_id'],
            'ingredient_name' => $row['ingredient_name'],
            'ingredient_code' => $row['ingredient_code'],
            'base_unit_code' => $row['base_unit_code'],
            'quantity' => $row['quantity'],
            'min_stock' => $row['min_stock'],
            'is_low' => $row['is_low'],
        ];

        if ($this->canSeeCost) {
            $shape['value_amount'] = (string) $row['value_amount'];
            $shape['average_unit_cost'] = $row['average_unit_cost'];
        }

        return $shape;
    }
}
