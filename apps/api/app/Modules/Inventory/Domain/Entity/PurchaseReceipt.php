<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Domain\Entity;

use App\Modules\Inventory\Domain\Enum\ReceiptStatus;
use App\Shared\Domain\Exception\BusinessRuleViolation;
use App\Shared\Domain\ValueObject\Money;
use App\Shared\Presentation\Http\ErrorCode;
use DateTimeImmutable;

/**
 * What a shop bought, from whom, and for how much.
 *
 * A receipt is a DRAFT until it is POSTED, and only posting moves stock or
 * changes a cost. A posted receipt is never edited: its figures are what the
 * shop actually paid and ledger entries already derive from them, so a
 * correction is a reversing entry rather than an UPDATE (CLAUDE.md §7).
 *
 * Immutable and framework-free (§3, §16).
 */
final readonly class PurchaseReceipt
{
    /**
     * @param  list<PurchaseReceiptLine>  $lines
     */
    public function __construct(
        public ?string $id,
        public string $storeId,
        public string $code,
        public ?string $supplierId,
        public ReceiptStatus $status,
        public ?DateTimeImmutable $purchasedAt,
        public ?DateTimeImmutable $receivedAt,
        public ?DateTimeImmutable $postedAt,
        public ?string $postedBy,
        public Money $subtotal,
        public Money $discount,
        public Money $shipping,
        public Money $total,
        public ?string $note,
        public array $lines,
        public ?string $supplierName = null,
    ) {}

    /**
     * The rule that decides whether posting may proceed.
     *
     * Separate from the action so the same answer holds wherever a receipt is
     * posted from - an endpoint today, an import or a scheduled job later.
     */
    public function assertPostable(): void
    {
        if ($this->status === ReceiptStatus::Posted) {
            throw new BusinessRuleViolation(
                ErrorCode::InvalidStateTransition,
                'This receipt has already been posted',
                [['field' => 'status', 'message' => 'Phiếu nhập này đã được ghi sổ rồi.']],
            );
        }

        if ($this->status === ReceiptStatus::Cancelled) {
            throw new BusinessRuleViolation(
                ErrorCode::InvalidStateTransition,
                'A cancelled receipt cannot be posted',
                [['field' => 'status', 'message' => 'Phiếu nhập đã huỷ không thể ghi sổ.']],
            );
        }

        if ($this->lines === []) {
            throw new BusinessRuleViolation(
                ErrorCode::ValidationFailed,
                'A receipt with no lines moves no stock',
                [['field' => 'items', 'message' => 'Phiếu nhập phải có ít nhất một dòng nguyên liệu.']],
            );
        }
    }

    /** @return list<int> each line's own total, the weights freight is shared by */
    public function lineWeights(): array
    {
        return array_map(
            static fn (PurchaseReceiptLine $line): int => $line->lineTotal->amount,
            $this->lines,
        );
    }
}
