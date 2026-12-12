<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Application\DTO;

use App\Modules\Catalog\Domain\Enum\CatalogStatus;
use App\Modules\Catalog\Domain\ValueObject\ProductAttributes;

/**
 * A product write as the caller asked for it.
 *
 * The transport is already gone by this point: amounts are Money, statuses are
 * enums, and the category is either an id or a name to resolve. That is what
 * lets the same use case serve the HTTP endpoint today and a future AI tool or
 * import without either of them reaching into the other's concerns (CLAUDE.md
 * sections 3 and 11).
 */
final readonly class ProductInput
{
    /**
     * @param  list<VariantInput>  $variants
     */
    public function __construct(
        public string $name,
        public CatalogStatus $status,
        public array $variants,
        public ?string $slug = null,
        public ?string $categoryId = null,
        /** Resolved against this store's categories, created when it is new. */
        public ?string $categoryName = null,
        public ?string $description = null,
        /** Null keeps what is stored; a new product is tracked. */
        public ?bool $inventoryTracking = null,
        public ?string $imageUrl = null,
        public ?string $icon = null,
        /** Null keeps what is stored. */
        public ?ProductAttributes $attributes = null,
        /**
         * True when the write did not mention the description, so the stored
         * one survives. Distinct from sending null, which clears it - the
         * same distinction as {@see VariantInput}'s `keepCostPrice`.
         */
        public bool $keepDescription = false,
        /**
         * Which modifier groups this dish asks, or null when the write did
         * not mention them.
         *
         * The null matters, and is the same distinction `VariantInput`'s
         * `keepCostPrice` draws: an empty array means "detach every group",
         * while null means "this edit has nothing to say about modifiers" and
         * the stored attachments are kept. Most product edits - a price, a
         * rename, a new photo - are the second, and treating them as the
         * first would silently strip the toppings off a dish.
         *
         * @var list<string>|null
         */
        public ?array $modifierGroupIds = null,
    ) {}
}
