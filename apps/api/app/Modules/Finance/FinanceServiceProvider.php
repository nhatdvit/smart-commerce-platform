<?php

declare(strict_types=1);

namespace App\Modules\Finance;

use App\Modules\Finance\Application\Contract\ProvidesExpenseTotals;
use App\Modules\Finance\Domain\Contract\ExpenseCategoryRepository;
use App\Modules\Finance\Domain\Contract\ExpenseRepository;
use App\Modules\Finance\Domain\Entity\Expense;
use App\Modules\Finance\Infrastructure\Persistence\EloquentExpenseCategoryRepository;
use App\Modules\Finance\Infrastructure\Persistence\EloquentExpenseRepository;
use App\Modules\Finance\Infrastructure\Persistence\EloquentExpenseTotalsProvider;
use App\Modules\Finance\Presentation\Policy\ExpensePolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/**
 * Finance module wiring.
 *
 * Registered explicitly in bootstrap/providers.php rather than auto-discovered,
 * so the set of active modules stays one readable list (CLAUDE.md section 4).
 */
final class FinanceServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Stateless repositories: one instance per container is enough.
        $this->app->singleton(ExpenseRepository::class, EloquentExpenseRepository::class);
        $this->app->singleton(ExpenseCategoryRepository::class, EloquentExpenseCategoryRepository::class);
        $this->app->singleton(ProvidesExpenseTotals::class, EloquentExpenseTotalsProvider::class);
    }

    public function boot(): void
    {
        // The policy guards the DOMAIN expense, not the Eloquent row, so
        // authorization is expressed against the business object.
        Gate::policy(Expense::class, ExpensePolicy::class);
    }
}
