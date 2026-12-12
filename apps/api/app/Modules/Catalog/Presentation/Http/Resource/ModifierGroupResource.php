<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Presentation\Http\Resource;

use App\Modules\Catalog\Domain\Entity\ModifierGroup;
use App\Modules\Catalog\Domain\Entity\ModifierOption;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A modifier group as the admin screens read it.
 *
 * Wraps the DOMAIN group, not an Eloquent row, so the response shape is
 * decided here and cannot drift with a column rename (CLAUDE.md section 16).
 *
 * `cost_price` is omitted entirely, not nulled, for a viewer without
 * `inventory.cost.read` - the same shape {@see ProductResource} uses, and for
 * the same reason: a null would tell such a viewer that a figure exists and
 * is being withheld. Within the key, a null means something else again and is
 * deliberate: nobody has recorded what this topping costs.
 *
 * `is_required` is derived, never stored: see the group entity for why the
 * schema holds one pair of numbers rather than a number and a flag.
 *
 * @property-read ModifierGroup $resource
 */
final class ModifierGroupResource extends JsonResource
{
    public function __construct(mixed $resource, private readonly bool $canSeeCost = false)
    {
        parent::__construct($resource);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $group = $this->resource;
        $canSeeCost = $this->canSeeCost;

        return [
            'id' => $group->id,
            'name' => $group->name,
            'help_text' => $group->helpText,
            'min_select' => $group->minSelect,
            'max_select' => $group->maxSelect,
            'required' => $group->isRequired(),
            'allows_multiple' => $group->allowsMultiple(),
            'status' => $group->status->value,
            'sort_order' => $group->sortOrder,
            'options' => array_map(
                static function (ModifierOption $option) use ($canSeeCost): array {
                    $shape = [
                        'id' => $option->id,
                        'name' => $option->name,
                        // Money is always an object with its currency, and the
                        // amount is a string: a JSON number cannot hold 64-bit
                        // dong safely in every client (CLAUDE.md section 6).
                        'price_delta' => $option->priceDelta->jsonSerialize(),
                        'is_available' => $option->isAvailable,
                        'status' => $option->status->value,
                        'sort_order' => $option->sortOrder,
                    ];

                    if ($canSeeCost) {
                        // Null means unrecorded, never free.
                        $shape['cost_price'] = $option->costPrice?->jsonSerialize();
                    }

                    return $shape;
                },
                $group->options,
            ),
        ];
    }
}
