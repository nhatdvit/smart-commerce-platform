<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application\Action;

use App\Modules\Inventory\Application\DTO\PurchaseReceiptInput;
use App\Modules\Inventory\Domain\Contract\IngredientRepository;
use App\Modules\Inventory\Domain\Contract\PurchaseReceiptRepository;
use App\Modules\Inventory\Domain\Entity\PurchaseReceipt;
use App\Shared\Application\Audit\AuditEntry;
use App\Shared\Application\Contract\RecordsAuditTrail;
use App\Shared\Domain\Exception\BusinessRuleViolation;
use App\Shared\Presentation\Http\ErrorCode;
use Illuminate\Support\Facades\DB;

/**
 * Records a goods receipt as a DRAFT.
 *
 * Creating moves no stock and changes no cost - that is `PostPurchaseReceipt`.
 * The split exists because entering a delivery and committing it are
 * different moments in a shop: someone types the invoice in, someone checks
 * it against the goods, and only then does it become true.
 */
final readonly class CreatePurchaseReceipt
{
    public function __construct(
        private PurchaseReceiptRepository $receipts,
        private IngredientRepository $ingredients,
        private RecordsAuditTrail $audit,
    ) {}

    public function handle(string $storeId, PurchaseReceiptInput $input): PurchaseReceipt
    {
        return DB::transaction(function () use ($storeId, $input): PurchaseReceipt {
            if ($input->lines === []) {
                throw new BusinessRuleViolation(
                    ErrorCode::ValidationFailed,
                    'A receipt needs at least one line',
                    [['field' => 'items', 'message' => 'Phiếu nhập phải có ít nhất một dòng nguyên liệu.']],
                );
            }

            // A discount cannot exceed the goods it discounts. Stricter than
            // the table's `total_amount >= 0` CHECK on purpose: posting
            // spreads the discount across the lines, and a discount larger
            // than the subtotal would take more off a line than the line is
            // worth. Checked here for the same reason as the loop below - a
            // 422 beats a 500 from a constraint.
            if ($input->discount->amount > $input->subtotal()->amount) {
                throw new BusinessRuleViolation(
                    ErrorCode::ValidationFailed,
                    'A discount cannot exceed the subtotal it applies to',
                    [[
                        'field' => 'discount_amount',
                        'message' => 'Chiết khấu không được lớn hơn tổng tiền hàng.',
                    ]],
                );
            }

            // Checked here rather than left to the foreign key: a 422 naming
            // the offending line is a better answer than a 500 from a
            // constraint, and it also proves the ingredient is THIS store's.
            foreach ($input->lines as $index => $line) {
                if ($this->ingredients->findInStore($storeId, $line->ingredientId) === null) {
                    throw new BusinessRuleViolation(
                        ErrorCode::ValidationFailed,
                        'An ingredient on this receipt does not belong to this store',
                        [[
                            'field' => sprintf('items.%d.ingredient_id', $index),
                            'message' => 'Nguyên liệu này không thuộc cửa hàng.',
                        ]],
                    );
                }
            }

            $receipt = $this->receipts->createDraft(
                $storeId,
                $this->receipts->nextCode($storeId),
                $input,
            );

            $this->audit->record(
                AuditEntry::for('inventory.purchase-receipt.create', 'purchase_receipt', (string) $receipt->id, [
                    'code' => $receipt->code,
                    'line_count' => count($receipt->lines),
                    'total_amount' => $receipt->total->amount,
                ])->inStore($storeId),
            );

            return $receipt;
        });
    }
}
