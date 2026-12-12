<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Application\DTO;

/**
 * How much of a window's cost of goods is actually known.
 *
 * The most important object in this module, and the reason the report is
 * trustworthy. A gross-profit figure computed over lines where two thirds have
 * no recorded cost is not a small error - it is a number that looks right and
 * says the shop earns far more than it does. Every answer this module gives
 * therefore travels with its own coverage, and the screen refuses to headline
 * a profit figure that is mostly guesswork.
 */
final readonly class CostCoverage
{
    public function __construct(
        /** Order lines in the window that carry a cost snapshot. */
        public int $costedLineCount,
        /** Order lines with no cost snapshot: unknown, never free. */
        public int $uncostedLineCount,
        /**
         * Uncosted lines whose dish has a cost price recorded TODAY, so the
         * report can offer an estimate - clearly labelled as one.
         *
         * @var list<string> dish names, for "these dishes have no cost yet"
         */
        public array $uncostedProductNames,
        /** Uncosted lines that could not even be estimated: no cost anywhere. */
        public int $unestimableLineCount,
    ) {}

    public function lineCount(): int
    {
        return $this->costedLineCount + $this->uncostedLineCount;
    }

    /** Every line sold in the window carries a recorded cost. */
    public function isComplete(): bool
    {
        return $this->uncostedLineCount === 0;
    }

    /** Null when nothing was sold: a ratio of nothing is not zero per cent. */
    public function ratio(): ?float
    {
        $lines = $this->lineCount();

        return $lines === 0 ? null : round($this->costedLineCount / $lines, 4);
    }
}
