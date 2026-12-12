<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Domain\Contract;

use App\Modules\Catalog\Domain\Entity\ModifierGroup;
use App\Modules\Catalog\Domain\Enum\CatalogStatus;

/**
 * Persistence seam for modifier groups and their options.
 *
 * Same shape and same guarantee as {@see ProductRepository}: every method
 * takes a store id, so there is no way to ask this repository a question that
 * is not scoped to one store (CLAUDE.md sections 3 and 8).
 *
 * No cursor pagination here, unlike products, and that is deliberate rather
 * than an omission. A shop configures a handful of groups - "Nhân bánh",
 * "Topping", "Mức đá" - not a catalogue of them, and the admin screen needs
 * all of them at once anyway to offer them as checkboxes on a product. If a
 * store ever grows past a screenful, this is the method to revisit.
 */
interface ModifierGroupRepository
{
    /** Null when the group does not exist, or belongs to another store. */
    public function findInStore(string $storeId, string $groupId): ?ModifierGroup;

    /**
     * Every group in the store, in `sort_order`, with its options.
     *
     * @param  list<CatalogStatus>  $statuses  empty means every status
     * @return list<ModifierGroup>
     */
    public function allInStore(string $storeId, array $statuses = []): array;

    /**
     * Which of `$groupIds` exist in this store and may still be attached.
     *
     * Archived groups are excluded: attaching a retired group to a product
     * would put a question on a dish that no screen is willing to render.
     * The caller compares the answer with what it asked for and refuses the
     * difference, which is how a group id from another store is caught.
     *
     * @param  list<string>  $groupIds
     * @return list<string>
     */
    public function listableIdsInStore(string $storeId, array $groupIds): array;

    /**
     * Whether a live group in this store already carries this name.
     *
     * Case-insensitive, and ignoring archived rows, exactly as the product
     * rule works and the unique index enforces.
     */
    public function liveNameExists(string $storeId, string $name, ?string $exceptGroupId = null): bool;

    /** Returns the group as stored, with its generated ids. */
    public function create(ModifierGroup $group): ModifierGroup;

    /**
     * Replaces a stored group and its option set.
     *
     * An option absent from $group is archived, never deleted: an order line
     * may have sold it, and the snapshot alone is not where a report looks
     * for what the shop offers (CLAUDE.md section 7).
     */
    public function update(string $groupId, ModifierGroup $group): ModifierGroup;
}
