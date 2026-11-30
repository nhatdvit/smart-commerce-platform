<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Presentation\Http\Resource;

use App\Modules\Inventory\Domain\Entity\PurchaseReceipt;
use App\Modules\Inventory\Domain\Entity\PurchaseReceiptLine;
use App\Shared\Presentation\Http\IsoTimestamp;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The `PurchaseReceipt` schema.
 *
 * `base_quantity` and `landed_cost_amount` are null on a DRAFT and filled in
 * on posting. That is not an omission: before posting, nobody has decided
 * what conversion or what share of freight applies, and inventing the figures
 * early would let a later edit to a unit conversion silently change what a
 * past delivery cost.
 *
 * @property-read PurchaseReceipt $resource
 */
final class PurchaseReceiptResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $receipt = $this->resource;

        return [
            'id' => $receipt->id,
            'store_id' => $receipt->storeId,
            'code' => $receipt->code,
            'supplier_id' => $receipt->supplierId,
            'status' => $receipt->status->value,
            'purchased_at' => IsoTimestamp::of($receipt->purchasedAt),
            'received_at' => IsoTimestamp::of($receipt->receivedAt),
            'posted_at' => IsoTimestamp::of($receipt->postedAt),
            'posted_by' => $receipt->postedBy,
            'subtotal_amount' => $receipt->subtotal->jsonSerialize(),
            'discount_amount' => $receipt->discount->jsonSerialize(),
            'shipping_amount' => $receipt->shipping->jsonSerialize(),
            'total_amount' => $receipt->total->jsonSerialize(),
            'note' => $receipt->note,
            'items' => array_map(
                static fn (PurchaseReceiptLine $line): array => [
                    'id' => $line->id,
                    'ingredient_id' => $line->ingredientId,
                    'quantity' => $line->quantity->value,
                    'unit_id' => $line->unitId,
                    'unit_price' => $line->unitPrice,
                    'line_total_amount' => $line->lineTotal->jsonSerialize(),
                    'base_quantity' => $line->baseQuantity?->value,
                    'landed_cost_amount' => $line->landedCost?->jsonSerialize(),
                ],
                $receipt->lines,
            ),
        ];
    }
}
