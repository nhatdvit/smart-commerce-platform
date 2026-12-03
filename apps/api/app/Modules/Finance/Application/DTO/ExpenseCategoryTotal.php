<?php

declare(strict_types=1);

namespace App\Modules\Finance\Application\DTO;

use App\Shared\Domain\ValueObject\Money;

/** One line of the spending breakdown: a heading and what it cost. */
final readonly class ExpenseCategoryTotal
{
    public function __construct(
        public string $categoryId,
        public string $categoryName,
        public Money $amount,
    ) {}
}
