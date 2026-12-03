<?php

declare(strict_types=1);

namespace App\Modules\Finance\Application\DTO;

use App\Modules\Finance\Domain\Enum\ExpenseCategoryStatus;

/** One spending heading as the caller asked for it. */
final readonly class ExpenseCategoryInput
{
    public function __construct(
        public string $name,
        public ExpenseCategoryStatus $status = ExpenseCategoryStatus::Active,
        public int $sortOrder = 0,
    ) {}
}
