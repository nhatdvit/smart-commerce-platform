<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Domain\Contract;

use App\Modules\Inventory\Application\DTO\PurchaseReceiptInput;
use App\Modules\Inventory\Domain\Entity\PurchaseReceipt;

/**
 * Persistence seam for goods receipts.
 *
 * `findForUpdate` exists separately from `findInStore` because posting a
 * receipt is a read-modify-write that two people can start at once: without
 * the row lock, a receipt could be posted twice and its stock counted twice.
 */
interface PurchaseReceiptRepository
{
    public function findInStore(string $storeId, string $receiptId): ?PurchaseReceipt;

    /** The same read, locking the row. Must be called inside a transaction. */
    public function findForUpdate(string $storeId, string $receiptId): ?PurchaseReceipt;

    /**
     * @param  list<string>  $statuses  empty means every status
     * @return array{items: list<PurchaseReceipt>, next_cursor: string|null, has_more: bool}
     */
    public function paginate(string $storeId, array $statuses, ?string $cursor, int $limit): array;

    /** Stores a DRAFT receipt and its lines. */
    public function createDraft(string $storeId, string $code, PurchaseReceiptInput $input): PurchaseReceipt;

    /**
     * Marks a receipt POSTED and records what each line actually landed at.
     *
     * @param  array<string, array{base_quantity: string, landed_cost_amount: int}>  $lineResults  keyed by line id
     */
    public function markPosted(
        string $storeId,
        string $receiptId,
        string $postedBy,
        array $lineResults,
    ): PurchaseReceipt;

    /** The next receipt code for this store, e.g. "PN-20261130-0003". */
    public function nextCode(string $storeId): string;
}
