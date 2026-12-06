<?php

declare(strict_types=1);

namespace App\Modules\Payment\Domain\Enum;

/**
 * The payment lifecycle - a state machine of its own.
 *
 * Independent of the order's status (CLAUDE.md section 6). An order can be
 * COMPLETED with its payment still PENDING: that is an uncollected cash order,
 * and the whole reason the two are never one column.
 *
 * Only authorized staff move a payment to `Paid`, and only after seeing the
 * real money in the bank or in the till. A generated QR, a screenshot or an
 * "I have transferred" click is never proof of funds.
 */
enum PaymentStatus: string
{
    case Pending = 'PENDING';
    case Processing = 'PROCESSING';
    case Paid = 'PAID';
    case Failed = 'FAILED';
    case PartiallyRefunded = 'PARTIALLY_REFUNDED';
    case Refunded = 'REFUNDED';

    /** Money was seen at some point, so the payment carries a `paid_at`. */
    public function isSettled(): bool
    {
        return match ($this) {
            self::Paid, self::PartiallyRefunded, self::Refunded => true,
            self::Pending, self::Processing, self::Failed => false,
        };
    }

    /** Still owed: the till or the reconciliation queue has work to do. */
    public function isOutstanding(): bool
    {
        return $this === self::Pending || $this === self::Processing;
    }

    /**
     * A transfer the counter now owns, rather than one nobody has touched.
     *
     * `PROCESSING` is the customer's own report (never proof of funds) and
     * `PAID` is a named staff member's confirmation of the real bank credit.
     * Either one means the order in front of it is a live order somebody has
     * to accept or refuse, so both belong in the triage queue and both make
     * `PENDING_PAYMENT -> CONFIRMED` a decision staff may take by hand
     * (CLAUDE.md section 6, "Order confirmation independent of payment
     * confirmation").
     *
     * `PAID` matters here because placing the order after a confirmation runs
     * through the outbox: for up to a minute - longer if the queue is behind -
     * the order is still `PENDING_PAYMENT` while its money is already in the
     * bank, and an order that drops out of the queue in that window is an
     * order nobody serves.
     */
    public function awaitsOrderDecision(): bool
    {
        return match ($this) {
            self::Processing, self::Paid => true,
            self::Pending, self::Failed, self::PartiallyRefunded, self::Refunded => false,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Chờ thanh toán',
            self::Processing => 'Đang xử lý',
            self::Paid => 'Đã thanh toán',
            self::Failed => 'Thất bại',
            self::PartiallyRefunded => 'Hoàn một phần',
            self::Refunded => 'Đã hoàn tiền',
        };
    }
}
