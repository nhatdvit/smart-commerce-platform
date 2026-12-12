<?php

declare(strict_types=1);

namespace App\Modules\Order\Presentation\Http\Resource;

use App\Modules\Order\Domain\Entity\OrderItem;
use App\Modules\Order\Domain\ValueObject\OrderItemModifier;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The `OrderItem` schema from the designed contract.
 *
 * Everything here is the snapshot stored on the line. Nothing is read from the
 * catalogue, which is the whole point: a receipt from today does not change
 * when a dish - or one of its toppings - is renamed tomorrow (CLAUDE.md
 * section 6).
 *
 * `unit_price` of a modifier is per unit of THIS line, not per order, and
 * `modifiers_total` is their sum per unit. The line total already includes
 * them: (unit_price + modifiers_total) x quantity, which is also a CHECK
 * constraint on `order_items`.
 *
 * No cost figures here at all. This resource is served to the customer who
 * placed the order as well as to staff, and what a topping costs the shop is
 * not a customer's business (CLAUDE.md section 8).
 *
 * @property-read OrderItem $resource
 */
final class OrderItemResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $item = $this->resource;

        return [
            'id' => $item->id,
            'product_id' => $item->productId,
            'variant_id' => $item->variantId,
            'product_name' => $item->productName,
            'variant_name' => $item->variantName,
            'quantity' => $item->quantity,
            'note' => $item->note,
            'unit_price' => $item->unitPrice->jsonSerialize(),
            'modifiers_total' => $item->modifiersTotal->jsonSerialize(),
            'line_total' => $item->lineTotal->jsonSerialize(),
            'modifiers' => array_map(
                static fn (OrderItemModifier $modifier): array => [
                    'id' => $modifier->id,
                    'group_id' => $modifier->groupId,
                    'option_id' => $modifier->optionId,
                    'group_name' => $modifier->groupName,
                    'option_name' => $modifier->optionName,
                    'unit_price' => $modifier->unitPrice->jsonSerialize(),
                ],
                $item->modifiers,
            ),
        ];
    }
}
