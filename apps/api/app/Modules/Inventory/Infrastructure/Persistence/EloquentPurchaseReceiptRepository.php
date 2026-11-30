<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Infrastructure\Persistence;

use App\Modules\Inventory\Application\DTO\PurchaseReceiptInput;
use App\Modules\Inventory\Domain\Contract\PurchaseReceiptRepository;
use App\Modules\Inventory\Domain\Entity\PurchaseReceipt;
use App\Modules\Inventory\Domain\Entity\PurchaseReceiptLine;
use App\Modules\Inventory\Domain\Enum\ReceiptStatus;
use App\Modules\Inventory\Domain\ValueObject\Quantity;
use App\Modules\Inventory\Infrastructure\Persistence\Model\PurchaseReceipt as ReceiptModel;
use App\Modules\Inventory\Infrastructure\Persistence\Model\PurchaseReceiptItem;
use App\Shared\Domain\ValueObject\Money;
use Illuminate\Support\Facades\DB;

/** Goods receipts, on Eloquent. Store-scoped on every path. */
final readonly class EloquentPurchaseReceiptRepository implements PurchaseReceiptRepository
{
    private const int MAX_LIMIT = 100;

    public function findInStore(string $storeId, string $receiptId): ?PurchaseReceipt
    {
        $row = ReceiptModel::query()
            ->with('items')
            ->where('store_id', $storeId)
            ->whereKey($receiptId)
            ->first();

        return $row === null ? null : $this->toEntity($row);
    }

    public function findForUpdate(string $storeId, string $receiptId): ?PurchaseReceipt
    {
        // Lock the header, then read the lines. Locking the header alone is
        // enough: nothing may add lines to a receipt once posting has begun,
        // because posting is the only writer and it holds this lock.
        $row = ReceiptModel::query()
            ->where('store_id', $storeId)
            ->whereKey($receiptId)
            ->lockForUpdate()
            ->first();

        if ($row === null) {
            return null;
        }

        $row->load('items');

        return $this->toEntity($row);
    }

    /**
     * @param  list<string>  $statuses
     * @return array{items: list<PurchaseReceipt>, next_cursor: string|null, has_more: bool}
     */
    public function paginate(string $storeId, array $statuses, ?string $cursor, int $limit): array
    {
        $limit = max(1, min($limit, self::MAX_LIMIT));

        $query = ReceiptModel::query()->with('items')->where('store_id', $storeId);

        if ($statuses !== []) {
            $query->whereIn('status', $statuses);
        }

        if ($cursor !== null && $cursor !== '') {
            $query->where('id', '<', $cursor);
        }

        $rows = $query->orderByDesc('id')->limit($limit + 1)->get();

        $hasMore = $rows->count() > $limit;
        $page = $hasMore ? $rows->take($limit) : $rows;
        $last = $page->last();

        return [
            'items' => array_values($page->map(fn (ReceiptModel $row): PurchaseReceipt => $this->toEntity($row))->all()),
            'next_cursor' => $hasMore && $last instanceof ReceiptModel ? $last->id : null,
            'has_more' => $hasMore,
        ];
    }

    public function createDraft(string $storeId, string $code, PurchaseReceiptInput $input): PurchaseReceipt
    {
        $receipt = ReceiptModel::query()->create([
            'store_id' => $storeId,
            'code' => $code,
            'supplier_id' => $input->supplierId,
            'status' => ReceiptStatus::Draft->value,
            'purchased_at' => $input->purchasedAt,
            'received_at' => $input->receivedAt,
            // Never taken from the client: the subtotal IS the sum of the
            // lines, and the table carries the same rule as a CHECK.
            'subtotal_amount' => $input->subtotal()->amount,
            'discount_amount' => $input->discount->amount,
            'shipping_amount' => $input->shipping->amount,
            'total_amount' => $input->total()->amount,
            'note' => $input->note,
        ]);

        foreach ($input->lines as $index => $line) {
            PurchaseReceiptItem::query()->create([
                'store_id' => $storeId,
                'receipt_id' => $receipt->id,
                'ingredient_id' => $line->ingredientId,
                'quantity' => $line->quantity->value,
                'unit_id' => $line->unitId,
                'unit_price' => $line->unitPrice,
                'line_total_amount' => $line->lineTotal()->amount,
                'sort_order' => $index,
            ]);
        }

        return $this->toEntity($receipt->refresh()->load('items'));
    }

    /**
     * @param  array<string, array{base_quantity: string, landed_cost_amount: int}>  $lineResults
     */
    public function markPosted(
        string $storeId,
        string $receiptId,
        string $postedBy,
        array $lineResults,
    ): PurchaseReceipt {
        foreach ($lineResults as $lineId => $result) {
            PurchaseReceiptItem::query()
                ->where('store_id', $storeId)
                ->whereKey($lineId)
                ->update([
                    'base_quantity' => $result['base_quantity'],
                    'landed_cost_amount' => $result['landed_cost_amount'],
                ]);
        }

        ReceiptModel::query()
            ->where('store_id', $storeId)
            ->whereKey($receiptId)
            ->update([
                'status' => ReceiptStatus::Posted->value,
                'posted_at' => now(),
                'posted_by' => $postedBy,
            ]);

        $row = ReceiptModel::query()->with('items')->whereKey($receiptId)->sole();

        return $this->toEntity($row);
    }

    /**
     * The next code for this store, e.g. "PN-20261130-0003".
     *
     * Per store and per day, counted from what already exists. A collision
     * would be caught by the unique index on (store_id, code) rather than
     * producing a duplicate.
     */
    public function nextCode(string $storeId): string
    {
        $day = now()->format('Ymd');
        $prefix = 'PN-'.$day.'-';

        $taken = DB::table('purchase_receipts')
            ->where('store_id', $storeId)
            ->where('code', 'like', $prefix.'%')
            ->count();

        return $prefix.str_pad((string) ($taken + 1), 4, '0', STR_PAD_LEFT);
    }

    private function toEntity(ReceiptModel $row): PurchaseReceipt
    {
        $lines = $row->items->map(function (PurchaseReceiptItem $item): PurchaseReceiptLine {
            /** @var numeric-string $unitPrice a NUMERIC column with a non-negative CHECK */
            $unitPrice = $item->unit_price;

            return new PurchaseReceiptLine(
                $item->id,
                $item->ingredient_id,
                Quantity::fromString($item->quantity),
                $item->unit_id,
                $unitPrice,
                Money::vnd($item->line_total_amount),
                $item->base_quantity === null ? null : Quantity::fromString($item->base_quantity),
                $item->landed_cost_amount === null ? null : Money::vnd($item->landed_cost_amount),
            );
        })->values()->all();

        /** @var list<PurchaseReceiptLine> $lines */
        return new PurchaseReceipt(
            $row->id,
            $row->store_id,
            $row->code,
            $row->supplier_id,
            $row->status,
            $row->purchased_at,
            $row->received_at,
            $row->posted_at,
            $row->posted_by,
            Money::vnd($row->subtotal_amount),
            Money::vnd($row->discount_amount),
            Money::vnd($row->shipping_amount),
            Money::vnd($row->total_amount),
            $row->note,
            $lines,
        );
    }
}
