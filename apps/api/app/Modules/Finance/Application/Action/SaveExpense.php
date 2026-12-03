<?php

declare(strict_types=1);

namespace App\Modules\Finance\Application\Action;

use App\Modules\Finance\Application\DTO\ExpenseInput;
use App\Modules\Finance\Domain\Contract\ExpenseCategoryRepository;
use App\Modules\Finance\Domain\Contract\ExpenseRepository;
use App\Modules\Finance\Domain\Entity\Expense;
use App\Modules\Finance\Domain\ValueObject\AllocationPeriod;
use App\Shared\Application\Audit\AuditEntry;
use App\Shared\Application\Contract\RecordsAuditTrail;
use App\Shared\Domain\Exception\BusinessRuleViolation;
use App\Shared\Presentation\Http\ErrorCode;
use Illuminate\Support\Facades\DB;

/**
 * Records or corrects one expense.
 *
 * Create and edit share a class because they share every rule; the only
 * difference is which id is written. The category check and the write are in
 * one transaction so a category archived mid-request cannot leave an expense
 * pointing at nothing.
 *
 * Audited on every path: an expense is a number that moves the shop's reported
 * profit, so who changed it and to what has to be answerable (CLAUDE.md §8).
 */
final readonly class SaveExpense
{
    public function __construct(
        private ExpenseRepository $expenses,
        private ExpenseCategoryRepository $categories,
        private RecordsAuditTrail $audit,
    ) {}

    public function handle(
        string $storeId,
        ExpenseInput $input,
        ?string $expenseId = null,
        ?string $actorId = null,
    ): Expense {
        return DB::transaction(function () use ($storeId, $input, $expenseId, $actorId): Expense {
            if ($input->categoryId !== null
                && $this->categories->findInStore($storeId, $input->categoryId) === null) {
                // Another store's category reads as missing rather than
                // forbidden: confirming the id exists elsewhere would be an
                // enumeration oracle (CLAUDE.md section 8).
                throw new BusinessRuleViolation(
                    ErrorCode::ValidationFailed,
                    'That expense category does not belong to this store',
                    [['field' => 'category_id', 'message' => 'Nhóm chi phí không tồn tại.']],
                );
            }

            // Both ends or neither. The request already rejects a half period,
            // and the database carries the same CHECK - this is the rule for
            // callers that are neither.
            if (($input->periodStart === null) !== ($input->periodEnd === null)) {
                throw new BusinessRuleViolation(
                    ErrorCode::ValidationFailed,
                    'An allocation period needs both a start and an end',
                    [['field' => 'period_end', 'message' => 'Vui lòng nhập cả ngày bắt đầu và kết thúc kỳ phân bổ.']],
                );
            }

            $period = $input->periodStart === null || $input->periodEnd === null
                ? null
                : AllocationPeriod::between($input->periodStart, $input->periodEnd);

            $draft = Expense::create(
                id: $expenseId,
                storeId: $storeId,
                categoryId: $input->categoryId,
                description: $input->description,
                amount: $input->amount,
                incurredOn: $input->incurredOn,
                period: $period,
                note: $input->note,
                recordedBy: $actorId,
            );

            $saved = $expenseId === null
                ? $this->expenses->create($draft)
                : $this->expenses->update($expenseId, $draft);

            $this->audit->record(
                AuditEntry::for(
                    $expenseId === null ? 'finance.expense.create' : 'finance.expense.update',
                    'expense',
                    (string) $saved->id,
                    [
                        'description' => $saved->description,
                        'total_amount' => (string) $saved->amount,
                        'incurred_on' => $saved->incurredOnDate(),
                        'category_id' => $saved->categoryId,
                        'period' => $saved->period === null
                            ? null
                            : $saved->period->startDate().'..'.$saved->period->endDate(),
                    ],
                )->inStore($storeId),
            );

            return $saved;
        });
    }
}
