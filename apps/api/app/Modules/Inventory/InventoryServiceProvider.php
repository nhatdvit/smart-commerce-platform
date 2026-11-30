<?php

declare(strict_types=1);

namespace App\Modules\Inventory;

use App\Modules\Inventory\Domain\Contract\StockLedger;
use App\Modules\Inventory\Infrastructure\Persistence\EloquentStockLedger;
use Illuminate\Support\ServiceProvider;

/**
 * Inventory module wiring.
 *
 * Registered explicitly in bootstrap/providers.php rather than auto-discovered,
 * so the set of active modules stays one readable list (CLAUDE.md section 4).
 */
final class InventoryServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Stateless: one instance per container is enough.
        $this->app->singleton(StockLedger::class, EloquentStockLedger::class);
    }
}
