<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Infrastructure\Persistence;

use App\Modules\Inventory\Domain\Contract\StockLedger;
use App\Modules\Inventory\Domain\Enum\MovementType;
use App\Modules\Inventory\Domain\ValueObject\Quantity;
use App\Modules\Inventory\Domain\ValueObject\StockLevel;
use App\Modules\Inventory\Domain\ValueObject\UnitCost;
use App\Modules\Inventory\Infrastructure\Persistence\Model\InventoryBalance;
use App\Modules\Inventory\Infrastructure\Persistence\Model\InventoryMovement;
use App\Shared\Domain\ValueObject\Money;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * The ledger, on PostgreSQL.
 *
 * The concurrency story, which is the only interesting part:
 *
 * Two staff members issuing the same ingredient at the same instant must not
 * both read "10 kg on hand" and both write "8 kg". `lockLevel()` takes a row
 * lock with SELECT ... FOR UPDATE, so the second transaction blocks until the
 * first commits and then re-reads the balance the first actually left. The
 * arithmetic itself is pure (StockLevel), so what is serialised is only the
 * read-modify-write around it.
 *
 * `post()` insists on being inside a transaction rather than opening its own.
 * Posting a receipt writes several movements plus the receipt's own status,
 * and all of it has to commit or none of it: a half-posted receipt would
 * leave stock that no document explains.
 */
final readonly class EloquentStockLedger implements StockLedger
{
    public function lockLevel(string $storeId, string $ingredientId): StockLevel
    {
        $this->assertInTransaction();

        $row = InventoryBalance::query()
            ->where('store_id', $storeId)
            ->where('ingredient_id', $ingredientId)
            ->lockForUpdate()
            ->first();

        return $row === null ? StockLevel::empty() : $this->toLevel($row);
    }

    public function level(string $storeId, string $ingredientId): StockLevel
    {
        $row = InventoryBalance::query()
            ->where('store_id', $storeId)
            ->where('ingredient_id', $ingredientId)
            ->first();

        return $row === null ? StockLevel::empty() : $this->toLevel($row);
    }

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
    ): StockLevel {
        $this->assertInTransaction();

        $amount = $quantity->abs();

        if ($amount->isZero()) {
            throw new RuntimeException('A stock movement of zero says nothing; refusing to record one');
        }

        $before = $this->lockLevel($storeId, $ingredientId);

        // The sign belongs to the movement type, never to the caller: this is
        // what makes "PURCHASE_IN that removes stock" unrepresentable.
        $after = $type->isInbound()
            ? $before->receive($amount, $cost)
            : $before->issue($amount);

        // What this movement itself was worth. An issue is valued at the
        // average it was held at, which is what makes COGS meaningful; an
        // inbound movement is valued at what was actually paid for it.
        $movementCost = $type->isInbound()
            ? $cost
            : $before->averageUnitCost->costOf($amount);

        $unitCost = $type->isInbound() && $amount->isPositive()
            ? UnitCost::fromTotalAndQuantity($cost, $amount)
            : $before->averageUnitCost;

        InventoryMovement::query()->create([
            'store_id' => $storeId,
            'ingredient_id' => $ingredientId,
            'type' => $type->value,
            'quantity' => $type->isInbound() ? $amount->value : $amount->negated()->value,
            'unit_cost' => $unitCost->value,
            'total_cost_amount' => $movementCost->amount,
            'balance_after' => $after->quantity->value,
            'average_unit_cost_after' => $after->averageUnitCost->value,
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'actor_id' => $actorId,
            'note' => $note,
            'occurred_at' => now(),
        ]);

        InventoryBalance::query()->upsert(
            [[
                'ingredient_id' => $ingredientId,
                'store_id' => $storeId,
                'quantity' => $after->quantity->value,
                'value_amount' => $after->value()->amount,
                'average_unit_cost' => $after->averageUnitCost->value,
                'updated_at' => now(),
            ]],
            ['ingredient_id'],
            ['quantity', 'value_amount', 'average_unit_cost', 'updated_at'],
        );

        return $after;
    }

    private function toLevel(InventoryBalance $row): StockLevel
    {
        return new StockLevel(
            Quantity::fromString($row->quantity),
            UnitCost::fromString($row->average_unit_cost),
        );
    }

    /**
     * The ledger is never correct outside a transaction.
     *
     * Checked rather than documented: a movement written without its balance,
     * or a balance without its movement, is the one failure mode this module
     * cannot recover from automatically.
     */
    private function assertInTransaction(): void
    {
        if (DB::transactionLevel() === 0) {
            throw new RuntimeException(
                'Stock may only be read for update or posted inside a database transaction',
            );
        }
    }
}
