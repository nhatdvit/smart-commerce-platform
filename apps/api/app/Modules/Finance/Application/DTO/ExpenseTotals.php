<?php

declare(strict_types=1);

namespace App\Modules\Finance\Application\DTO;

use App\Shared\Domain\ValueObject\Money;

/**
 * What a store spent over one window, already apportioned to it.
 *
 * `total` is the sum of `byCategory` plus `uncategorised`; the breakdown is
 * kept beside the total rather than derived from it so a reader never has to
 * add up a list to learn the headline figure.
 */
final readonly class ExpenseTotals
{
    public function __construct(
        public Money $total,
        /** @var list<ExpenseCategoryTotal> highest first */
        public array $byCategory,
        /** Expenses recorded without a category, grouped into one figure. */
        public Money $uncategorised,
        /** How many expense records contributed anything to this window. */
        public int $recordCount,
        /** How many of those were spread over a period wider than this window. */
        public int $allocatedRecordCount,
    ) {}
}
