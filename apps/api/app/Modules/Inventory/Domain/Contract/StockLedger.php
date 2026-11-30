<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Domain\Contract;

use App\Modules\Inventory\Domain\Enum\MovementType;
use App\Modules\Inventory\Domain\ValueObject\Quantity;
use App\Modules\Inventory\Domain\ValueObject\StockLevel;
use App\Shared\Domain\ValueObject\Money;

/**
 * The one way stock ever changes.
 *
 * There is deliberately no "set the balance to X" method. Every change goes
 * through `post()`, which writes a movement and the balance it produces in
 * the same transaction, so a balance that cannot be explained by the ledger
 * is unrepresentable rather than merely discouraged (CLAUDE.md section 6).
 *
 * Store-scoped throughout: every method takes a store id, so a cross-store
 * read or write is impossible by construction (section 8).
 */
interface StockLedger
{
    /**
     * Read the current level, locking the balance row for update.
     *
     * Must be called inside a transaction. The lock is what makes two staff
     * members issuing the same ingredient at the same moment safe: the second
     * waits, re-reads, and averages against what the first actually left.
     */
    public function lockLevel(string $storeId, string $ingredientId): StockLevel;

    /**
     * Record one movement and the balance it leaves behind.
     *
     * `$quantity` is unsigned; the sign is derived from `$type`, so a caller
     * cannot write an inbound movement that secretly removes stock.
     *
     * @return StockLevel the level after this movement
     */
    public function post(
        string $storeId,
        string $ingredientId,
        MovementType $type,
        Quantity $quantity,
        Money $cost,
        ?string $referenceType = null,
        ?string $referenceId = null,
        ?string $actorId = null,
        ?string $note = null,
    ): StockLevel;

    /** Current level without locking, for reads that are not about to write. */
    public function level(string $storeId, string $ingredientId): StockLevel;
}
