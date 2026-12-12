<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Domain\Entity;

use App\Modules\Catalog\Domain\Enum\CatalogStatus;
use App\Shared\Domain\Exception\BusinessRuleViolation;
use App\Shared\Domain\ValueObject\Money;
use App\Shared\Presentation\Http\ErrorCode;

/**
 * One sellable shape of a product: a size, a portion, a bottle.
 *
 * The price here is master data - a default. What a customer pays is the menu
 * item's price, because that is per store and per menu (CLAUDE.md section 6).
 *
 * `costPrice` is master data in the same sense and is what the shop spends to
 * make one of these. It is NULLABLE, and null means "nobody has said", not
 * zero: a zero cost reads as a hundred per cent margin, which is the one
 * figure a profit report must never invent. Entered by hand today; computed
 * from a recipe when Phase 2 of
 * docs/specifications/inventory-costing-phase0.md lands, into this same field.
 */
final class ProductVariant
{
    private function __construct(
        public readonly ?string $id,
        public readonly ?string $sku,
        public readonly string $name,
        public readonly Money $basePrice,
        public readonly CatalogStatus $status,
        public readonly int $sortOrder,
        /** What one of these costs the shop. Null when it is not known. */
        public readonly ?Money $costPrice = null,
    ) {}

    /**
     * @param  string|null  $id  null for a variant that does not exist yet
     */
    public static function create(
        ?string $id,
        ?string $sku,
        string $name,
        Money $basePrice,
        CatalogStatus $status,
        int $sortOrder = 0,
        ?Money $costPrice = null,
    ): self {
        $name = trim($name);

        if ($name === '') {
            throw new BusinessRuleViolation(
                ErrorCode::ValidationFailed,
                'A variant needs a name',
            );
        }

        // Negative money is not a discount, it is a mistake: a variant that
        // pays the customer to take it would flow straight into order totals.
        if ($basePrice->isNegative()) {
            throw new BusinessRuleViolation(
                ErrorCode::ValidationFailed,
                'A variant price cannot be negative',
            );
        }

        // A negative cost is not a rebate, it is a mistake, and it would make
        // the margin on this dish read as better than the price allows.
        if ($costPrice !== null && $costPrice->isNegative()) {
            throw new BusinessRuleViolation(
                ErrorCode::ValidationFailed,
                'A variant cost price cannot be negative',
            );
        }

        return new self(
            $id,
            $sku === null || trim($sku) === '' ? null : trim($sku),
            $name,
            $basePrice,
            $status,
            $sortOrder,
            $costPrice,
        );
    }

    /**
     * What this dish earns per unit, or null when the cost is unknown.
     *
     * Null rather than the price itself, deliberately: a dish with no recorded
     * cost has an unknown margin, not a perfect one.
     */
    public function unitMargin(): ?Money
    {
        return $this->costPrice === null ? null : $this->basePrice->minus($this->costPrice);
    }
}
