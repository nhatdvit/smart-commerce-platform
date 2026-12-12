<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Domain\ValueObject;

use App\Shared\Domain\ValueObject\Money;

/**
 * What is on the shelf, and what it is worth.
 *
 * Quantity and average cost travel together because neither is meaningful
 * alone: receiving stock changes both at once, and issuing it changes one
 * while deliberately leaving the other alone. Keeping them in one immutable
 * value makes "apply a receipt" and "apply an issue" total functions that can
 * be unit tested without a database.
 *
 * `averageUnitCost` is the authority; `value()` is derived from it. The other
 * way round - storing a rounded value and dividing to get the cost - would
 * feed the rounding error back into the next average.
 */
final readonly class StockLevel
{
    public function __construct(
        public Quantity $quantity,
        public UnitCost $averageUnitCost,
    ) {}

    public static function empty(): self
    {
        return new self(Quantity::zero(), UnitCost::zero());
    }

    /** What the shelf is worth right now, rounded once for reporting. */
    public function value(): Money
    {
        $money = $this->averageUnitCost->costOf($this->quantity);

        return $this->quantity->isNegative() ? Money::vnd(-$money->amount) : $money;
    }

    /**
     * Stock arriving, at what it actually cost.
     *
     * The moving weighted average:
     *
     *     new average = (held value + incoming value) / (held qty + incoming qty)
     *
     * "Held value" is computed from the stored average rather than read from
     * the rounded money column, so the ratio never inherits a rounding error.
     *
     * Two cases deliberately keep the previous average instead:
     *
     *  - the resulting quantity is zero: there is nothing to average over, and
     *    a zero cost would make the next receipt look like the first one ever;
     *  - the shelf is or becomes negative: a negative quantity is a
     *    bookkeeping gap, not a holding whose cost can be averaged. Negative
     *    stock is allowed here by design, so this case is real rather than
     *    theoretical.
     */
    public function receive(Quantity $incoming, Money $incomingCost): self
    {
        $newQuantity = $this->quantity->plus($incoming);

        if (! $newQuantity->isPositive() || ! $this->quantity->isPositive()) {
            // Still carry the stock; just do not pretend to a new average.
            $average = $this->quantity->isPositive() || ! $newQuantity->isPositive()
                ? $this->averageUnitCost
                : UnitCost::fromTotalAndQuantity($incomingCost, $incoming);

            return new self($newQuantity, $average);
        }

        $heldValue = $this->averageUnitCost->costOf($this->quantity);
        $totalValue = Money::vnd($heldValue->amount + $incomingCost->amount);

        return new self($newQuantity, UnitCost::fromTotalAndQuantity($totalValue, $newQuantity));
    }

    /**
     * Stock leaving, valued at the average it was held at.
     *
     * Issuing never changes the average - that is what "weighted average"
     * means, and it is why selling at a loss shows up as a thin margin rather
     * than as a cheaper shelf.
     */
    public function issue(Quantity $outgoing): self
    {
        return new self($this->quantity->minus($outgoing->abs()), $this->averageUnitCost);
    }
}
