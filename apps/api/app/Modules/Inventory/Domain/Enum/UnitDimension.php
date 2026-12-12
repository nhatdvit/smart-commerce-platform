<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Domain\Enum;

/**
 * What a unit measures.
 *
 * Conversion within a dimension is universal - a kilogram is a thousand
 * grams in every kitchen. Conversion ACROSS dimensions is not: a tin of
 * condensed milk weighs 380 g, but that is a fact about that product, not
 * about tins. Crossing a boundary therefore needs a per-ingredient
 * conversion, and the domain refuses to guess one.
 */
enum UnitDimension: string
{
    case Mass = 'MASS';
    case Volume = 'VOLUME';
    case Count = 'COUNT';
}
