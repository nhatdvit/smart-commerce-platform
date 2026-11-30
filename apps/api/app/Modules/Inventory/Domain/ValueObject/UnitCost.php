<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Domain\ValueObject;

use App\Shared\Domain\ValueObject\Money;
use InvalidArgumentException;
use JsonSerializable;

/**
 * What one base unit of an ingredient costs, in dong.
 *
 * This is the class the whole costing design turns on, so it is worth being
 * explicit about why it is not `Money`.
 *
 * A unit cost is a RATIO, not an amount anybody is charged. Seven kilos of
 * pork bought for 300.000d is 42.857,142857d per kilo - a number that does
 * not exist in whole dong. Storing it as whole dong would not merely be
 * imprecise, it would be systematically wrong: every issue from the shelf
 * would multiply the rounding error by the quantity issued, and the value of
 * the shelf would drift away from the ledger that produced it.
 *
 * So the ratio keeps six decimal places, and rounding happens exactly once,
 * at `costOf()` - the boundary where a ratio becomes money somebody owes.
 * That boundary is the only place in this module where a decimal becomes an
 * integer (approved 2026-11-30, docs/specifications/open-decisions.md).
 *
 * Storage:   NUMERIC(18,6)
 * Transport: decimal string
 */
final readonly class UnitCost implements JsonSerializable
{
    /** Matches NUMERIC(18,6). */
    public const int SCALE = 6;

    /** @param numeric-string $value */
    private function __construct(public string $value) {}

    public static function zero(): self
    {
        return new self(bcadd('0', '0', self::SCALE));
    }

    public static function fromString(string $value): self
    {
        $trimmed = trim($value);

        if (preg_match('/^\d{1,18}(\.\d{1,12})?$/', $trimmed) !== 1) {
            throw new InvalidArgumentException(
                sprintf('Unit cost must be a non-negative decimal, got "%s"', $value),
            );
        }

        /** @var numeric-string&non-empty-string $trimmed the regex above is the proof */
        return new self(Quantity::round($trimmed, self::SCALE));
    }

    /**
     * The cost per base unit implied by paying `$total` for `$quantity`.
     *
     * A zero or negative quantity has no meaningful unit cost - you cannot
     * divide what you paid across nothing - so the caller is told to decide,
     * rather than being handed a zero that would quietly poison the average.
     */
    public static function fromTotalAndQuantity(Money $total, Quantity $quantity): self
    {
        if (! $quantity->isPositive()) {
            throw new InvalidArgumentException(
                'Cannot derive a unit cost from a non-positive quantity',
            );
        }

        $raw = bcdiv((string) $total->amount, $quantity->value, self::SCALE + 6);

        return new self(Quantity::round($raw, self::SCALE));
    }

    /**
     * What `$quantity` of this ingredient is worth, as real money.
     *
     * The one rounding boundary. Everything upstream of here is exact.
     */
    public function costOf(Quantity $quantity): Money
    {
        $raw = bcmul($this->value, $quantity->abs()->value, self::SCALE + 4);

        return Money::vnd((int) Quantity::round($raw, 0));
    }

    public function isZero(): bool
    {
        return bccomp($this->value, '0', self::SCALE) === 0;
    }

    public function equals(self $other): bool
    {
        return bccomp($this->value, $other->value, self::SCALE) === 0;
    }

    public function jsonSerialize(): string
    {
        return $this->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
