<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Domain\Service;

use App\Modules\Inventory\Domain\Entity\UnitOfMeasure;
use App\Modules\Inventory\Domain\ValueObject\Quantity;
use App\Shared\Domain\Exception\BusinessRuleViolation;
use App\Shared\Presentation\Http\ErrorCode;

/**
 * Turns "2 kg", "1 tray" or "3 tins" into the ingredient's base unit.
 *
 * Two kinds of conversion, and the difference is the whole point of this
 * class:
 *
 *  - WITHIN a dimension the factor is universal. A kilogram is a thousand
 *    grams in every kitchen, so `units.factor_to_base` answers it.
 *
 *  - ACROSS dimensions there is no universal answer. A tray holds thirty
 *    eggs and a tin of condensed milk weighs 380 g, but neither is true of
 *    trays or tins in general. Only a per-ingredient conversion can say, and
 *    where none exists this class REFUSES rather than guessing - a guessed
 *    factor would silently mis-cost every dish using that ingredient.
 *
 * Framework-free: it is handed the rows it needs, so it can be unit tested
 * without a database (CLAUDE.md sections 3 and 12).
 */
final readonly class UnitConverter
{
    /**
     * @param  array<string, numeric-string>  $ingredientConversions  from_unit_id => base quantity per one of that unit
     */
    public function __construct(private array $ingredientConversions = []) {}

    /**
     * Express `$quantity`, given in `$from`, in terms of `$base`.
     *
     * A per-ingredient conversion wins over the universal factor when both
     * exist: a shop that has said "one of our trays is 28 eggs" means it.
     */
    public function toBase(
        Quantity $quantity,
        UnitOfMeasure $from,
        UnitOfMeasure $base,
    ): Quantity {
        $override = $this->ingredientConversions[(string) $from->id] ?? null;

        if ($override !== null) {
            return $quantity->scaledBy($override);
        }

        if ($from->id === $base->id) {
            return $quantity;
        }

        if ($from->dimension !== $base->dimension) {
            throw new BusinessRuleViolation(
                ErrorCode::ValidationFailed,
                sprintf(
                    'No conversion from %s to %s for this ingredient',
                    $from->code,
                    $base->code,
                ),
                [[
                    'field' => 'unit_id',
                    'message' => sprintf(
                        'Chưa khai báo quy đổi từ "%s" sang "%s" cho nguyên liệu này.',
                        $from->name,
                        $base->name,
                    ),
                ]],
            );
        }

        // Same dimension: both factors are relative to the dimension's base,
        // so going through it converts between any two of them.
        $inDimensionBase = $from->toBase($quantity);

        if ($base->isBase()) {
            return $inDimensionBase;
        }

        return $inDimensionBase->scaledBy(bcdiv('1', $base->factorToBase, 12));
    }
}
