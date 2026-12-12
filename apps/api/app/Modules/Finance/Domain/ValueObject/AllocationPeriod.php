<?php

declare(strict_types=1);

namespace App\Modules\Finance\Domain\ValueObject;

use App\Shared\Domain\Exception\BusinessRuleViolation;
use App\Shared\Domain\ValueObject\Money;
use App\Shared\Presentation\Http\ErrorCode;
use Carbon\CarbonImmutable;

/**
 * The stretch of days an expense is spread over, and the arithmetic that
 * answers "how much of it falls inside the window I am looking at?".
 *
 * A shop pays rent once a month. Booked whole on the day it was paid, it makes
 * one day of the month look catastrophic and the other twenty-nine look better
 * than they are - and the dashboard's default window is a single day. Spreading
 * it is therefore not a nicety: it is the difference between a profit figure an
 * owner can act on and one that misleads them every morning.
 *
 * Why this is a value object in the domain rather than a SQL expression:
 *
 *   - The arithmetic is exact integer dong. `amount / days` in SQL is floating
 *     point, and a report that silently loses a dong per day for a year is the
 *     kind of error CLAUDE.md section 6 forbids outright.
 *   - It has to be unit-testable without a database, because the rounding rule
 *     below is the only place the total is held together.
 *
 * ## The rounding rule
 *
 * 10.000.000d over 31 days is 322.580d a day with 20d left over. Those 20d stay
 * with the LAST day of the period. That makes the split exact: read the whole
 * period and you get the whole amount back; read any set of windows that covers
 * the period without overlapping and the parts still add up to the amount. Any
 * other rule - rounding each day, or dropping the remainder - breaks one of
 * those two properties.
 */
final readonly class AllocationPeriod
{
    private function __construct(
        /** Civil dates, normalised to UTC midnight so day arithmetic is exact. */
        public CarbonImmutable $start,
        public CarbonImmutable $end,
    ) {}

    /** The whole amount lands on one day: a one-off purchase, a repair. */
    public static function day(CarbonImmutable $day): self
    {
        $normalised = self::normalise($day);

        return new self($normalised, $normalised);
    }

    public static function between(CarbonImmutable $start, CarbonImmutable $end): self
    {
        $from = self::normalise($start);
        $to = self::normalise($end);

        if ($from->greaterThan($to)) {
            throw new BusinessRuleViolation(
                ErrorCode::ValidationFailed,
                'An allocation period cannot end before it starts',
                [['field' => 'period_end', 'message' => 'Ngày kết thúc phải sau ngày bắt đầu.']],
            );
        }

        return new self($from, $to);
    }

    /** Inclusive of both ends: a single day is one day, not zero. */
    public function dayCount(): int
    {
        return (int) $this->start->diffInDays($this->end) + 1;
    }

    public function isSingleDay(): bool
    {
        return $this->start->equalTo($this->end);
    }

    /**
     * The part of `amount` that falls inside the civil window `from`..`to`.
     *
     * Both ends inclusive, because a window of figures is a set of days, not a
     * half-open interval of instants: "01/12 to 31/12" has to include the 31st.
     */
    public function shareWithin(Money $amount, CarbonImmutable $from, CarbonImmutable $to): Money
    {
        $windowStart = self::normalise($from);
        $windowEnd = self::normalise($to);

        $overlapStart = $this->start->greaterThan($windowStart) ? $this->start : $windowStart;
        $overlapEnd = $this->end->lessThan($windowEnd) ? $this->end : $windowEnd;

        if ($overlapStart->greaterThan($overlapEnd)) {
            return Money::zero();
        }

        $totalDays = $this->dayCount();
        $overlapDays = (int) $overlapStart->diffInDays($overlapEnd) + 1;

        // The window covers the whole period, so there is nothing to divide:
        // returning the amount itself cannot lose a remainder.
        if ($overlapDays >= $totalDays) {
            return $amount;
        }

        $perDay = intdiv($amount->amount, $totalDays);
        $share = $perDay * $overlapDays;

        if ($overlapEnd->equalTo($this->end)) {
            $share += $amount->amount % $totalDays;
        }

        return Money::vnd($share);
    }

    /** `Y-m-d`, the form the DATE column and the API both use. */
    public function startDate(): string
    {
        return $this->start->format('Y-m-d');
    }

    public function endDate(): string
    {
        return $this->end->format('Y-m-d');
    }

    /**
     * A civil date, free of the instant it arrived as.
     *
     * UTC on purpose: these are dates in the store's own calendar, already
     * decided before they got here, and reinterpreting them in a zone with a
     * daylight-saving jump would make one "day" 23 hours long and the day
     * arithmetic above wrong by one.
     */
    private static function normalise(CarbonImmutable $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date->format('Y-m-d'), 'UTC')->startOfDay();
    }
}
