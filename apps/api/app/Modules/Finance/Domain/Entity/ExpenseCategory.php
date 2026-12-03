<?php

declare(strict_types=1);

namespace App\Modules\Finance\Domain\Entity;

use App\Modules\Finance\Domain\Enum\ExpenseCategoryStatus;
use App\Shared\Domain\Exception\BusinessRuleViolation;
use App\Shared\Domain\ValueObject\DisplayName;
use App\Shared\Presentation\Http\ErrorCode;

/**
 * One heading a shop groups its spending under: rent, wages, electricity.
 *
 * Store-scoped and editable, because what a shop wants to see its costs broken
 * down by is a business decision nobody has handed this project (CLAUDE.md
 * section 15). A fixed list would have to be guessed, and the guess would then
 * need a migration to correct.
 */
final readonly class ExpenseCategory
{
    private function __construct(
        public ?string $id,
        public string $storeId,
        public string $name,
        public string $nameKey,
        public int $sortOrder,
        public ExpenseCategoryStatus $status,
    ) {}

    public static function create(
        ?string $id,
        string $storeId,
        string $name,
        int $sortOrder = 0,
        ExpenseCategoryStatus $status = ExpenseCategoryStatus::Active,
    ): self {
        $name = DisplayName::normalise($name);

        if ($name === '') {
            throw new BusinessRuleViolation(
                ErrorCode::ValidationFailed,
                'An expense category needs a name',
                [['field' => 'name', 'message' => 'Vui lòng nhập tên nhóm chi phí.']],
            );
        }

        return new self($id, $storeId, $name, DisplayName::key($name), $sortOrder, $status);
    }
}
