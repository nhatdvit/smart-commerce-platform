<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Domain\Entity;

use App\Modules\Inventory\Domain\Enum\UnitDimension;
use App\Modules\Inventory\Domain\ValueObject\Quantity;
use App\Shared\Domain\Exception\BusinessRuleViolation;
use App\Shared\Presentation\Http\ErrorCode;

/**
 * A unit of measure, and what it is worth in its own base unit.
 *
 * Global reference data: a kilogram means the same thing in every shop, so
 * this is the one table in the module without a store id.
 *
 * Immutable and framework-free (CLAUDE.md sections 3 and 16).
 */
final readonly class UnitOfMeasure
{
    /**
     * @param  string|null  $baseUnitId  null when this unit IS the base of its dimension
     * @param  numeric-string  $factorToBase  how many base units one of these is; "1" for a base unit
     */
    private function __construct(
        public ?string $id,
        public string $code,
        public string $name,
        public UnitDimension $dimension,
        public ?string $baseUnitId,
        public string $factorToBase,
    ) {}

    /** @param numeric-string $factorToBase */
    public static function create(
        ?string $id,
        string $code,
        string $name,
        UnitDimension $dimension,
        ?string $baseUnitId,
        string $factorToBase,
    ): self {
        if (preg_match('/^[a-z][a-z0-9_]{0,15}$/', $code) !== 1) {
            throw new BusinessRuleViolation(
                ErrorCode::ValidationFailed,
                'Unit code must be lower-case letters, digits or underscores',
            );
        }

        // A base unit with a factor other than 1, or a derived unit with no
        // parent, is a half-stated rule. The database carries the same CHECK.
        if ($baseUnitId === null && bccomp($factorToBase, '1', 6) !== 0) {
            throw new BusinessRuleViolation(
                ErrorCode::ValidationFailed,
                'A base unit must have a conversion factor of exactly 1',
            );
        }

        if ($baseUnitId !== null && bccomp($factorToBase, '0', 6) <= 0) {
            throw new BusinessRuleViolation(
                ErrorCode::ValidationFailed,
                'A conversion factor must be greater than zero',
            );
        }

        return new self($id, $code, $name, $dimension, $baseUnitId, $factorToBase);
    }

    public function isBase(): bool
    {
        return $this->baseUnitId === null;
    }

    /** Convert an amount expressed in this unit into its dimension's base unit. */
    public function toBase(Quantity $quantity): Quantity
    {
        return $this->isBase() ? $quantity : $quantity->scaledBy($this->factorToBase);
    }
}
