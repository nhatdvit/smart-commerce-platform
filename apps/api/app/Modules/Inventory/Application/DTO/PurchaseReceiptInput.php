<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application\DTO;

use App\Shared\Domain\ValueObject\Money;
use DateTimeImmutable;

/**
 * A validated goods receipt, on its way to being stored as a DRAFT.
 *
 * `subtotal` is not accepted from the client: it is the sum of the lines, and
 * taking a client's word for it would let the stored total disagree with the
 * lines that produced it. The database carries the same rule as a CHECK.
 */
final readonly class PurchaseReceiptInput
{
    /** @param list<PurchaseReceiptLineInput> $lines */
    public function __construct(
        public ?string $supplierId,
        public ?DateTimeImmutable $purchasedAt,
        public ?DateTimeImmutable $receivedAt,
        public Money $discount,
        public Money $shipping,
        public ?string $note,
        public array $lines,
    ) {}

    public function subtotal(): Money
    {
        $total = 0;

        foreach ($this->lines as $line) {
            $total += $line->lineTotal()->amount;
        }

        return Money::vnd($total);
    }

    /** Subtotal less discount, plus freight - the figure the shop paid. */
    public function total(): Money
    {
        return Money::vnd(
            $this->subtotal()->amount - $this->discount->amount + $this->shipping->amount,
        );
    }
}
