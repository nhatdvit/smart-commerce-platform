<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Application\DTO;

use App\Modules\Catalog\Domain\Enum\CatalogStatus;
use App\Shared\Domain\ValueObject\Money;

/** One variant as the caller asked for it, already parsed out of transport types. */
final readonly class VariantInput
{
    public function __construct(
        /** Present when the caller is updating an existing variant. */
        public ?string $id,
        public ?string $sku,
        public string $name,
        public Money $basePrice,
        public CatalogStatus $status,
        public int $sortOrder = 0,
        /** Null means the caller did not say what this costs - never zero. */
        public ?Money $costPrice = null,
        /**
         * True when the write did not mention the cost at all, so an existing
         * variant keeps the one it has. Distinct from sending null, which
         * clears it: most edits - a price, a rename, retiring a dish - have
         * nothing to say about cost and must not erase it.
         */
        public bool $keepCostPrice = false,
        /** The same for the SKU: true keeps the stored one. */
        public bool $keepSku = false,
    ) {}
}
