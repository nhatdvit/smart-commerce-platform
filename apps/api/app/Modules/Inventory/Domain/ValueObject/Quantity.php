<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Domain\ValueObject;

use InvalidArgumentException;
use JsonSerializable;

/**
 * An exact amount of something on a shelf.
 *
 * Decimal, not integer: half a kilo of pork and 1,5 litres of stock are
 * ordinary entries, and `Money`'s whole-dong model cannot hold them. Decimal,
 * not float: 0.1 + 0.2 is not 0.3 in binary floating point, and a stock ledger
 * that drifts by a thousandth per movement is a ledger nobody can reconcile
 * (CLAUDE.md section 6 forbids floats for exact arithmetic).
 *
 * The arithmetic is bcmath, which operates on decimal strings, so the value is
 * carried as a string end to end: PostgreSQL NUMERIC(18,4) in, string through
 * PHP, decimal string out over the wire. It is never cast to float on the way.
 *
 * Storage:   NUMERIC(18,4)
 * Transport: decimal string, for the same reason Money uses one
 */
final readonly class Quantity implements JsonSerializable
{
    /** Matches NUMERIC(18,4). Grams and millilitres need no more than this. */
    public const int SCALE = 4;

    /** Digits before the point that NUMERIC(18,4) can hold. */
    private const int MAX_INTEGER_DIGITS = 14;

    /** @param numeric-string $value */
    private function __construct(public string $value) {}

    public static function zero(): self
    {
        return new self(bcadd('0', '0', self::SCALE));
    }

    /**
     * Build from the transport or persistence representation.
     *
     * Accepts an optional sign, digits and an optional fractional part.
     * Exponent notation is rejected rather than parsed: "1e3" reaching a
     * stock ledger is far more likely to be a bug than an intention.
     */
    public static function fromString(string $value): self
    {
        $trimmed = trim($value);

        if (preg_match('/^-?\d{1,18}(\.\d{1,12})?$/', $trimmed) !== 1) {
            throw new InvalidArgumentException(
                sprintf('Quantity must be a plain decimal number, got "%s"', $value),
            );
        }

        /** @var numeric-string&non-empty-string $trimmed the regex above is the proof */
        $scaled = bcadd($trimmed, '0', self::SCALE);

        // bcadd truncates rather than rounds, so this also rejects a value
        // whose precision we would silently have thrown away.
        if (bccomp($scaled, $trimmed, 12) !== 0) {
            throw new InvalidArgumentException(
                sprintf('Quantity carries more than %d decimal places: "%s"', self::SCALE, $value),
            );
        }

        $digits = ltrim(explode('.', ltrim($scaled, '-'))[0], '0');

        if (strlen($digits) > self::MAX_INTEGER_DIGITS) {
            throw new InvalidArgumentException(
                sprintf('Quantity is too large to store: "%s"', $value),
            );
        }

        return new self($scaled);
    }

    public static function fromInt(int $value): self
    {
        return self::fromString((string) $value);
    }

    public function plus(self $other): self
    {
        return new self(bcadd($this->value, $other->value, self::SCALE));
    }

    public function minus(self $other): self
    {
        return new self(bcsub($this->value, $other->value, self::SCALE));
    }

    /** The same amount pointing the other way; an issue is a negative receipt. */
    public function negated(): self
    {
        return new self(bcmul($this->value, '-1', self::SCALE));
    }

    public function abs(): self
    {
        return $this->isNegative() ? $this->negated() : $this;
    }

    /**
     * Scale by a conversion factor, e.g. 2 kg at 1000 g per kg.
     *
     * The factor is a plain decimal string rather than a Quantity because it
     * is a ratio, not an amount of anything.
     */
    /** @param numeric-string $factor */
    public function scaledBy(string $factor): self
    {
        // Multiply at a wider scale first, then round once, so a factor like
        // 0.3333 does not lose a digit per step in a multi-step conversion.
        $wide = bcmul($this->value, $factor, self::SCALE + 6);

        return new self(self::round($wide, self::SCALE));
    }

    public function isZero(): bool
    {
        return bccomp($this->value, '0', self::SCALE) === 0;
    }

    public function isNegative(): bool
    {
        return bccomp($this->value, '0', self::SCALE) < 0;
    }

    public function isPositive(): bool
    {
        return bccomp($this->value, '0', self::SCALE) > 0;
    }

    /** -1, 0 or 1, like the spaceship operator. */
    public function compareTo(self $other): int
    {
        return bccomp($this->value, $other->value, self::SCALE);
    }

    public function equals(self $other): bool
    {
        return $this->compareTo($other) === 0;
    }

    public function jsonSerialize(): string
    {
        return $this->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }

    /**
     * Half-up rounding on a decimal string.
     *
     * bcmath truncates, and truncation is a bias: every movement would shave
     * a fraction off in the same direction, so a shelf would drift downwards
     * forever. Half-up is the single rounding policy this module uses, here
     * and in UnitCost, and it is tested.
     */
    /**
     * @param  numeric-string  $value
     * @return numeric-string
     */
    public static function round(string $value, int $scale): string
    {
        /** @var numeric-string&non-falsy-string $epsilon */
        $epsilon = '0.'.str_repeat('0', $scale).'5';

        return bccomp($value, '0', $scale + 8) >= 0
            ? bcadd($value, $epsilon, $scale)
            : bcsub($value, $epsilon, $scale);
    }
}
