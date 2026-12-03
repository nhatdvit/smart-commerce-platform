<?php

declare(strict_types=1);

namespace App\Modules\Finance\Application\Action;

use App\Modules\Finance\Application\DTO\ExpenseCategoryInput;
use App\Modules\Finance\Domain\Contract\ExpenseCategoryRepository;
use App\Modules\Finance\Domain\Entity\ExpenseCategory;
use App\Shared\Application\Audit\AuditEntry;
use App\Shared\Application\Contract\RecordsAuditTrail;
use App\Shared\Domain\Exception\BusinessRuleViolation;
use App\Shared\Domain\ValueObject\DisplayName;
use App\Shared\Presentation\Http\ErrorCode;
use Illuminate\Support\Facades\DB;

/**
 * Creates or renames one spending heading.
 *
 * The uniqueness check and the write share a transaction, and the database
 * carries the same rule as a unique index on `(store_id, name_key)`: two
 * people adding "Tiền điện" at the same moment must not end up with two
 * headings answering to one name.
 */
final readonly class SaveExpenseCategory
{
    public function __construct(
        private ExpenseCategoryRepository $categories,
        private RecordsAuditTrail $audit,
    ) {}

    public function handle(
        string $storeId,
        ExpenseCategoryInput $input,
        ?string $categoryId = null,
    ): ExpenseCategory {
        return DB::transaction(function () use ($storeId, $input, $categoryId): ExpenseCategory {
            $draft = ExpenseCategory::create(
                $categoryId,
                $storeId,
                $input->name,
                $input->sortOrder,
                $input->status,
            );

            if ($this->categories->nameExists($storeId, DisplayName::key($draft->name), $categoryId)) {
                throw new BusinessRuleViolation(
                    ErrorCode::ValidationFailed,
                    'This store already has an expense category with that name',
                    [['field' => 'name', 'message' => 'Đã có nhóm chi phí trùng tên.']],
                );
            }

            $saved = $categoryId === null
                ? $this->categories->create($draft)
                : $this->categories->update($categoryId, $draft);

            $this->audit->record(
                AuditEntry::for(
                    $categoryId === null ? 'finance.expense-category.create' : 'finance.expense-category.update',
                    'expense_category',
                    (string) $saved->id,
                    ['name' => $saved->name, 'status' => $saved->status->value],
                )->inStore($storeId),
            );

            return $saved;
        });
    }
}
