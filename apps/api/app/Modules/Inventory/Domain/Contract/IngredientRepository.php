<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Domain\Contract;

use App\Modules\Inventory\Domain\Entity\Ingredient;

/**
 * Persistence seam for ingredients.
 *
 * Store-scoped throughout, so a cross-store read is impossible by
 * construction rather than by remembering a where clause (CLAUDE.md §8).
 *
 * Nothing deletes: an ingredient that has ever moved is part of what a dish
 * cost, so retiring it is a status (§7).
 */
interface IngredientRepository
{
    /** Null when it does not exist, or belongs to another store. */
    public function findInStore(string $storeId, string $ingredientId): ?Ingredient;

    /**
     * A page of this store's ingredients.
     *
     * @param  list<string>  $statuses  empty means every status
     * @return array{items: list<Ingredient>, next_cursor: string|null, has_more: bool}
     */
    public function paginate(
        string $storeId,
        array $statuses,
        ?string $search,
        ?string $cursor,
        int $limit,
    ): array;

    /** Whether this store already uses this name among its live ingredients. */
    public function nameExists(string $storeId, string $nameKey, ?string $exceptId = null): bool;

    /** Whether this store already uses this code among its live ingredients. */
    public function codeExists(string $storeId, string $code, ?string $exceptId = null): bool;

    public function create(Ingredient $ingredient): Ingredient;

    public function update(string $ingredientId, Ingredient $ingredient): Ingredient;

    /**
     * This ingredient's own unit conversions, keyed by the unit converted from.
     *
     * @return array<string, numeric-string>
     */
    public function conversionsFor(string $storeId, string $ingredientId): array;
}
