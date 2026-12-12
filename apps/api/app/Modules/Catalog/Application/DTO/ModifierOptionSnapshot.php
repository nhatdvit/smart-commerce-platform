<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Application\DTO;

use App\Shared\Domain\ValueObject\Money;

/**
 * What another module is allowed to know about one modifier option.
 *
 * Customer-facing only. There is deliberately no cost price here, for the
 * same reason {@see VariantSnapshot} carries none: this object is what the
 * Menu module renders a storefront from, and one careless `jsonSerialize`
 * would publish the shop's margins. Checkout reads costs separately, through
 * {@see \App\Modules\Catalog\Application\Contract\ProvidesModifierOptionCosts}.
 */
final readonly class ModifierOptionSnapshot
{
    public function __construct(
        public string $optionId,
        public string $name,
        /** Added to the dish's unit price, per unit of the line. Never negative. */
        public Money $priceDelta,
        /** Listable AND not run out: whether a customer may pick it right now. */
        public bool $isSelectable,
        public int $sortOrder,
    ) {}
}
