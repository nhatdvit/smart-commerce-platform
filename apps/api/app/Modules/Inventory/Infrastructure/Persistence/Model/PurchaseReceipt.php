<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Infrastructure\Persistence\Model;

use App\Modules\Inventory\Domain\Enum\ReceiptStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Row mapper for `purchase_receipts`.
 *
 * Amounts are whole dong integers - these are sums the shop actually paid,
 * not ratios, so BIGINT is right here and NUMERIC would be wrong.
 *
 * @property string $id
 * @property string $store_id
 * @property string $code
 * @property string|null $supplier_id
 * @property ReceiptStatus $status
 * @property \Carbon\CarbonImmutable|null $purchased_at
 * @property \Carbon\CarbonImmutable|null $received_at
 * @property \Carbon\CarbonImmutable|null $posted_at
 * @property string|null $posted_by
 * @property int $subtotal_amount
 * @property int $discount_amount
 * @property int $shipping_amount
 * @property int $total_amount
 * @property string|null $note
 */
final class PurchaseReceipt extends Model
{
    use HasUuids;

    protected $table = 'purchase_receipts';

    protected $fillable = [
        'store_id', 'code', 'supplier_id', 'status', 'purchased_at', 'received_at',
        'posted_at', 'posted_by', 'subtotal_amount', 'discount_amount',
        'shipping_amount', 'total_amount', 'currency', 'invoice_image_url', 'note',
    ];

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }

    /** @return HasMany<PurchaseReceiptItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(PurchaseReceiptItem::class, 'receipt_id')->orderBy('sort_order');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => ReceiptStatus::class,
            'subtotal_amount' => 'integer',
            'discount_amount' => 'integer',
            'shipping_amount' => 'integer',
            'total_amount' => 'integer',
            'purchased_at' => 'immutable_datetime',
            'received_at' => 'immutable_datetime',
            'posted_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
