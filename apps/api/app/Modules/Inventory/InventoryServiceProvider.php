<?php

declare(strict_types=1);

namespace App\Modules\Inventory;

use App\Modules\Inventory\Domain\Contract\IngredientRepository;
use App\Modules\Inventory\Domain\Contract\PurchaseReceiptRepository;
use App\Modules\Inventory\Domain\Contract\StockLedger;
use App\Modules\Inventory\Domain\Contract\UnitRepository;
use App\Modules\Inventory\Domain\Entity\Ingredient;
use App\Modules\Inventory\Infrastructure\Persistence\EloquentIngredientRepository;
use App\Modules\Inventory\Infrastructure\Persistence\EloquentPurchaseReceiptRepository;
use App\Modules\Inventory\Infrastructure\Persistence\EloquentStockLedger;
use App\Modules\Inventory\Infrastructure\Persistence\EloquentUnitRepository;
use App\Modules\Inventory\Presentation\Policy\IngredientPolicy;
use Illuminate\Support\Facades\Gate;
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
        // Stateless repositories: one instance per container is enough.
        $this->app->singleton(StockLedger::class, EloquentStockLedger::class);
        $this->app->singleton(IngredientRepository::class, EloquentIngredientRepository::class);
        $this->app->singleton(UnitRepository::class, EloquentUnitRepository::class);
        $this->app->singleton(PurchaseReceiptRepository::class, EloquentPurchaseReceiptRepository::class);
    }

    public function boot(): void
    {
        // The policy guards the DOMAIN ingredient, not the Eloquent row, so
        // authorization is expressed against the business object.
        Gate::policy(Ingredient::class, IngredientPolicy::class);
    }
}
