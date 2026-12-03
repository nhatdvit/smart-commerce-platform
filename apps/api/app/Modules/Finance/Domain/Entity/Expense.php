<?php

declare(strict_types=1);

namespace App\Modules\Finance\Domain\Entity;

use App\Modules\Finance\Domain\ValueObject\AllocationPeriod;
use App\Shared\Domain\Exception\BusinessRuleViolation;
use App\Shared\Domain\ValueObject\DisplayName;
use App\Shared\Domain\ValueObject\Money;
use App\Shared\Presentation\Http\ErrorCode;
use Carbon\CarbonImmutable;

/**
 * One thing the shop paid for that is not the cost of a dish.
 *
 * The boundary matters and the report repeats it on screen: ingredients are
 * NOT expenses. A delivery of pork becomes stock, and stock becomes an order
 * line's `unit_cost_amount` when a dish sells. Recording it here as well would
 * subtract the same money twice and turn a profitable month into a loss on
 * paper.
 *
 * `incurredOn` is when the money left, as a civil date in the store's own
 * calendar. `period` is optional and says what stretch of days the money
 * BOUGHT - a month of rent, a quarter's insurance - so the report can charge
 * each day its share instead of all of it to one. Without a period the two are
 * the same day, which is right for a one-off purchase.
 */
final readonly class Expense
{
    private function __construct(
        public ?string $id,
        public string $storeId,
        public ?string $categoryId,
        public string $description,
        public Money $amount,
        public CarbonImmutable $incurredOn,
        public ?AllocationPeriod $period,
        public ?string $note,
        public ?string $recordedBy,
        /** Filled on read so a list does not need a second query; never stored. */
        public ?string $categoryName,
        /** Filled on read: who entered it, for the list. */
        public ?string $recordedByName,
    ) {}

    public static function create(
        ?string $id,
        string $storeId,
        ?string $categoryId,
        string $description,
        Money $amount,
        CarbonImmutable $incurredOn,
        ?AllocationPeriod $period = null,
        ?string $note = null,
        ?string $recordedBy = null,
        ?string $categoryName = null,
        ?string $recordedByName = null,
    ): self {
        $description = DisplayName::normalise($description);

        if ($description === '') {
            throw new BusinessRuleViolation(
                ErrorCode::ValidationFailed,
                'An expense needs a description',
                [['field' => 'description', 'message' => 'Vui lòng nhập nội dung khoản chi.']],
            );
        }

        // Zero is not an expense and a negative one is a refund, which this
        // project has no policy for (CLAUDE.md section 15). The database
        // carries the same rule as a CHECK.
        if ($amount->amount <= 0) {
            throw new BusinessRuleViolation(
                ErrorCode::ValidationFailed,
                'An expense amount must be greater than zero',
                [['field' => 'total_amount', 'message' => 'Số tiền phải lớn hơn 0.']],
            );
        }

        $note = $note === null ? null : trim($note);

        return new self(
            $id,
            $storeId,
            $categoryId,
            $description,
            $amount,
            CarbonImmutable::parse($incurredOn->format('Y-m-d'), 'UTC')->startOfDay(),
            $period,
            $note === '' ? null : $note,
            $recordedBy,
            $categoryName,
            $recordedByName,
        );
    }

    /**
     * The days this expense is charged to.
     *
     * No period means the day it was paid, which is why every caller can treat
     * an expense as spread without asking whether it is.
     */
    public function allocation(): AllocationPeriod
    {
        return $this->period ?? AllocationPeriod::day($this->incurredOn);
    }

    /** The part of this expense that belongs to the civil window `from`..`to`. */
    public function shareWithin(CarbonImmutable $from, CarbonImmutable $to): Money
    {
        return $this->allocation()->shareWithin($this->amount, $from, $to);
    }

    public function incurredOnDate(): string
    {
        return $this->incurredOn->format('Y-m-d');
    }
}
