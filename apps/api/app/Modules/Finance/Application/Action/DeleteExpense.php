<?php

declare(strict_types=1);

namespace App\Modules\Finance\Application\Action;

use App\Modules\Finance\Domain\Contract\ExpenseRepository;
use App\Shared\Application\Audit\AuditEntry;
use App\Shared\Application\Contract\RecordsAuditTrail;
use App\Shared\Domain\Exception\BusinessRuleViolation;
use App\Shared\Presentation\Http\ErrorCode;
use Illuminate\Support\Facades\DB;

/**
 * Removes one expense record.
 *
 * A real delete, unlike an order or a payment. Those are agreements with
 * someone else and have to survive (CLAUDE.md section 7); an expense is the
 * shop's own bookkeeping note, and a typo in it should be correctable without
 * leaving a tombstone in every report that follows. The audit trail keeps what
 * was removed and by whom, which is what makes the delete answerable.
 */
final readonly class DeleteExpense
{
    public function __construct(
        private ExpenseRepository $expenses,
        private RecordsAuditTrail $audit,
    ) {}

    public function handle(string $storeId, string $expenseId): void
    {
        DB::transaction(function () use ($storeId, $expenseId): void {
            $existing = $this->expenses->findInStore($storeId, $expenseId);

            if ($existing === null) {
                throw new BusinessRuleViolation(ErrorCode::ResourceNotFound, 'Expense not found');
            }

            // The figures go into the audit entry before the row is gone -
            // afterwards there is nothing left to read them from.
            $this->audit->record(
                AuditEntry::for('finance.expense.delete', 'expense', $expenseId, [
                    'description' => $existing->description,
                    'total_amount' => (string) $existing->amount,
                    'incurred_on' => $existing->incurredOnDate(),
                    'category_id' => $existing->categoryId,
                ])->inStore($storeId),
            );

            $this->expenses->delete($storeId, $expenseId);
        });
    }
}
