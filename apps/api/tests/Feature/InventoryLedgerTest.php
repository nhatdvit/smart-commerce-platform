<?php

declare(strict_types=1);

use App\Modules\Inventory\Domain\Contract\StockLedger;
use App\Modules\Inventory\Domain\Enum\MovementType;
use App\Modules\Inventory\Domain\ValueObject\Quantity;
use App\Modules\Inventory\Infrastructure\Persistence\Model\Ingredient;
use App\Modules\Inventory\Infrastructure\Persistence\Model\InventoryBalance;
use App\Modules\Inventory\Infrastructure\Persistence\Model\InventoryMovement;
use App\Modules\Inventory\Infrastructure\Persistence\Model\Unit;
use App\Modules\Store\Infrastructure\Persistence\Model\Store;
use App\Shared\Domain\ValueObject\Money;
use Illuminate\Support\Facades\DB;

/*
 * The ledger against real PostgreSQL.
 *
 * The unit tests prove the arithmetic; these prove the arithmetic survives
 * the round trip through NUMERIC columns, and that the balance and the
 * movements it came from can never disagree. SQLite is not used at any level
 * (open-decisions.md), which matters here: NUMERIC and FOR UPDATE are exactly
 * the behaviour being tested.
 */

function ledgerFixture(): array
{
    $store = Store::factory()->create();

    // Units are global reference data, so a second store reuses the gram
    // rather than minting its own - which is exactly what the unique index
    // on units.code enforces.
    $gram = Unit::query()->firstOrCreate(
        ['code' => 'g'],
        ['name' => 'Gram', 'dimension' => 'MASS', 'base_unit_id' => null, 'factor_to_base' => '1'],
    );

    $ingredient = Ingredient::query()->create([
        'store_id' => $store->id,
        'code' => 'THIT-GA',
        'name' => 'Thịt gà',
        'name_key' => 'thịt gà',
        'type' => 'RAW',
        'base_unit_id' => $gram->id,
        'status' => 'ACTIVE',
    ]);

    return [$store, $ingredient];
}

it('records a purchase and the balance it leaves behind', function (): void {
    [$store, $ingredient] = ledgerFixture();
    $ledger = app(StockLedger::class);

    DB::transaction(function () use ($ledger, $store, $ingredient): void {
        $ledger->post(
            $store->id,
            $ingredient->id,
            MovementType::PurchaseIn,
            Quantity::fromString('5000'),
            Money::vnd(500_000),
            'purchase_receipt',
            'receipt-1',
        );
    });

    $balance = InventoryBalance::query()->where('ingredient_id', $ingredient->id)->sole();

    expect((float) $balance->quantity)->toBe(5000.0)
        ->and($balance->value_amount)->toBe(500_000)
        // 500.000d for 5000 g is 100d per gram, exactly.
        ->and((float) $balance->average_unit_cost)->toBe(100.0);

    $movement = InventoryMovement::query()->where('ingredient_id', $ingredient->id)->sole();

    expect($movement->type)->toBe(MovementType::PurchaseIn)
        ->and((float) $movement->quantity)->toBe(5000.0)
        ->and($movement->total_cost_amount)->toBe(500_000)
        ->and($movement->reference_id)->toBe('receipt-1');
});

it('averages three purchases at different prices, through the database', function (): void {
    [$store, $ingredient] = ledgerFixture();
    $ledger = app(StockLedger::class);

    // The worked example from the approved specification, in grams:
    // 5 kg @ 100.000d/kg, 3 kg @ 110.000d/kg, 2 kg @ 120.000d/kg
    foreach ([['5000', 500_000], ['3000', 330_000], ['2000', 240_000]] as [$grams, $cost]) {
        DB::transaction(function () use ($ledger, $store, $ingredient, $grams, $cost): void {
            $ledger->post(
                $store->id, $ingredient->id, MovementType::PurchaseIn,
                Quantity::fromString($grams), Money::vnd($cost),
            );
        });
    }

    $balance = InventoryBalance::query()->where('ingredient_id', $ingredient->id)->sole();

    expect((float) $balance->quantity)->toBe(10000.0)
        ->and($balance->value_amount)->toBe(1_070_000)
        // 107.000d/kg is 107d/g.
        ->and((float) $balance->average_unit_cost)->toBe(107.0);
});

it('values an issue at the average it was held at, and leaves the average alone', function (): void {
    [$store, $ingredient] = ledgerFixture();
    $ledger = app(StockLedger::class);

    DB::transaction(function () use ($ledger, $store, $ingredient): void {
        $ledger->post($store->id, $ingredient->id, MovementType::PurchaseIn,
            Quantity::fromString('10000'), Money::vnd(1_070_000));
        $ledger->post($store->id, $ingredient->id, MovementType::SaleOut,
            Quantity::fromString('4000'), Money::vnd(0), 'order', 'order-1');
    });

    $issue = InventoryMovement::query()->where('type', 'SALE_OUT')->sole();

    expect((float) $issue->quantity)->toBe(-4000.0)
        // 4000 g at 107d/g. This figure IS the cost of goods sold.
        ->and($issue->total_cost_amount)->toBe(428_000);

    $balance = InventoryBalance::query()->where('ingredient_id', $ingredient->id)->sole();

    expect((float) $balance->quantity)->toBe(6000.0)
        ->and((float) $balance->average_unit_cost)->toBe(107.0);
});

it('lets stock go negative rather than refusing the movement', function (): void {
    // Approved on 2026-11-30: inventory records, it does not block. A shop
    // that forgot to enter a delivery must still be able to sell.
    [$store, $ingredient] = ledgerFixture();
    $ledger = app(StockLedger::class);

    DB::transaction(function () use ($ledger, $store, $ingredient): void {
        $ledger->post($store->id, $ingredient->id, MovementType::SaleOut,
            Quantity::fromString('250'), Money::vnd(0));
    });

    $balance = InventoryBalance::query()->where('ingredient_id', $ingredient->id)->sole();

    expect((float) $balance->quantity)->toBe(-250.0);
});

it('keeps the balance equal to the sum of its movements', function (): void {
    [$store, $ingredient] = ledgerFixture();
    $ledger = app(StockLedger::class);

    DB::transaction(function () use ($ledger, $store, $ingredient): void {
        $ledger->post($store->id, $ingredient->id, MovementType::PurchaseIn,
            Quantity::fromString('1000'), Money::vnd(100_000));
        $ledger->post($store->id, $ingredient->id, MovementType::SaleOut,
            Quantity::fromString('300'), Money::vnd(0));
        $ledger->post($store->id, $ingredient->id, MovementType::WasteOut,
            Quantity::fromString('50'), Money::vnd(0));
        $ledger->post($store->id, $ingredient->id, MovementType::AdjustmentIn,
            Quantity::fromString('25'), Money::vnd(2_500));
    });

    $summed = (float) InventoryMovement::query()
        ->where('ingredient_id', $ingredient->id)
        ->sum('quantity');

    $balance = InventoryBalance::query()->where('ingredient_id', $ingredient->id)->sole();

    // The invariant the whole design rests on: the cache equals the ledger.
    expect((float) $balance->quantity)->toBe($summed)
        ->and($summed)->toBe(675.0);
});

/*
 * Not tested here: the ledger's refusal to post outside a transaction.
 *
 * RefreshDatabase wraps every feature test in one, so `transactionLevel()` is
 * already 1 before the first line of any test body runs and the guard can
 * never trip. Writing a test that appeared to cover it would be worse than
 * leaving it uncovered, because it would pass for the wrong reason.
 *
 * The guard still earns its place: in a real request there is no ambient
 * transaction, so a caller that forgets DB::transaction() fails loudly on the
 * first movement rather than quietly writing a balance with no ledger entry
 * behind it.
 */

it('refuses a movement of nothing', function (): void {
    [$store, $ingredient] = ledgerFixture();

    expect(fn () => DB::transaction(fn () => app(StockLedger::class)->post(
        $store->id, $ingredient->id, MovementType::PurchaseIn,
        Quantity::zero(), Money::vnd(0),
    )))->toThrow(RuntimeException::class);
});

it('keeps one store out of another store ledger', function (): void {
    [$storeA, $ingredientA] = ledgerFixture();
    [$storeB] = ledgerFixture();

    DB::transaction(function () use ($storeA, $ingredientA): void {
        app(StockLedger::class)->post($storeA->id, $ingredientA->id,
            MovementType::PurchaseIn, Quantity::fromString('100'), Money::vnd(10_000));
    });

    // Asking store B about store A's ingredient reads an empty shelf, not
    // store A's stock.
    $level = app(StockLedger::class)->level($storeB->id, $ingredientA->id);

    expect($level->quantity->isZero())->toBeTrue();
});
