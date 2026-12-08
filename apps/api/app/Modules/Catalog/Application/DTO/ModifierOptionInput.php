<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Application\DTO;

use App\Modules\Catalog\Domain\Enum\CatalogStatus;
use App\Shared\Domain\ValueObject\Money;

/** One modifier option as the caller asked for it, already out of transport types. */
final readonly class ModifierOptionInput
{
    public function __construct(
        /** Present when the caller is updating an existing option. */
        public ?string $id,
        public string $name,
        public Money $priceDelta,
        public CatalogStatus $status,
        /** This morning's answer: false when the kitchen has run out. */
        public bool $isAvailable = true,
        public int $sortOrder = 0,
        /** Null means the caller did not say what this costs - never zero. */
        public ?Money $costPrice = null,
        /**
         * True when the write did not mention the cost at all, so an existing
         * option keeps the one it has. Distinct from sending null, which
         * clears it - the same rule {@see VariantInput} follows, and for the
         * same reason: a rename or a price change has nothing to say about
         * cost and must not erase it.
         */
        public bool $keepCostPrice = false,
    ) {}
}
