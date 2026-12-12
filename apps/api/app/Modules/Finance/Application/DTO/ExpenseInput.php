<?php

declare(strict_types=1);

namespace App\Modules\Finance\Application\DTO;

use App\Shared\Domain\ValueObject\Money;
use Carbon\CarbonImmutable;

/** One expense as the caller asked for it, already parsed out of transport types. */
final readonly class ExpenseInput
{
    public function __construct(
        public ?string $categoryId,
        public string $description,
        public Money $amount,
        /** Civil date in the store's calendar: when the money left. */
        public CarbonImmutable $incurredOn,
        /** Both or neither. Null means the whole amount lands on `incurredOn`. */
        public ?CarbonImmutable $periodStart = null,
        public ?CarbonImmutable $periodEnd = null,
        public ?string $note = null,
    ) {}
}
