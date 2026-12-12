<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Finance: what the shop spends that is not the cost of a dish.
 *
 * Rent, wages, electricity, gas, packaging, the delivery app's commission.
 * Everything that stands between gross profit and whether the month was
 * actually profitable (CLAUDE.md section 5 lists Reporting; this is the data
 * it had none of).
 *
 * What does NOT belong here, and the report says so on screen: money spent on
 * ingredients. A purchase receipt already becomes stock, and stock already
 * becomes `order_items.unit_cost_amount` when a dish sells. Recording a
 * delivery of pork as an expense as well would subtract it twice.
 *
 * ## Allocation, and why a period column exists
 *
 * A shop pays rent once a month. Recorded as a single figure on the day it was
 * paid, it makes the first of the month look catastrophic and every other day
 * look better than it is - and the dashboard's default window is ONE DAY. So
 * an expense may carry a period, and the report spreads it evenly across the
 * days in that period, counting only the part that falls inside the window
 * being read. `period_start`/`period_end` null means the whole amount lands on
 * `incurred_on`, which is what a one-off purchase of a new pot should do.
 *
 * The arithmetic is integer dong, done in PHP by `AllocationPeriod`, never in
 * SQL with floating point (CLAUDE.md section 6). The remainder of a division
 * that does not come out even stays with the last day of the period rather
 * than evaporating.
 */
return new class extends Migration
{
    public function up(): void
    {
        /*
         * Categories are per store and editable, because what a shop wants to
         * see its spending grouped by is a business decision this project has
         * not been told the answer to (CLAUDE.md section 15: keep it
         * configurable, do not invent policy). A fixed enum would have to be
         * guessed, and a wrong guess becomes a migration.
         */
        Schema::create('expense_categories', function (Blueprint $table): void {
            $table->uuid('id');
            $table->primary('id');
            $table->uuid('store_id');
            $table->string('name', 120);
            // Accent- and case-folded, the same convention the rest of the
            // schema uses for "two names a human would call the same".
            $table->string('name_key', 120);
            $table->integer('sort_order')->default(0);
            $table->string('status', 20)->default('ACTIVE');
            // DATETIME, not TIMESTAMP: MariaDB's TIMESTAMP range ends in 2038. The
            // application writes UTC (config/app.php timezone).
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->unique(['store_id', 'name_key']);
            // Target for the composite foreign key below, so an expense can
            // never point at another store's category.
            $table->unique(['id', 'store_id']);
            $table->index(['store_id', 'sort_order']);

            $table->foreign('store_id')->references('id')->on('stores')->cascadeOnDelete();
        });

        Schema::create('expenses', function (Blueprint $table): void {
            $table->uuid('id');
            $table->primary('id');
            $table->uuid('store_id');
            // Nullable: an expense nobody has filed yet is still money spent,
            // and refusing to record it until a category exists would push the
            // operator into inventing one.
            $table->uuid('category_id')->nullable();
            $table->string('description', 200);
            $table->bigInteger('total_amount');
            $table->char('currency', 3)->default('VND');
            // The civil date in the STORE's timezone, not an instant: "tiền
            // điện ngày 2/12" is a day, and which instant that started at
            // depends on the store (CLAUDE.md section 6).
            $table->date('incurred_on');
            $table->date('period_start')->nullable();
            $table->date('period_end')->nullable();
            $table->text('note')->nullable();
            // Who entered it. Kept for the audit trail; the row outlives the
            // account, so the account going away must not take it with it.
            $table->uuid('recorded_by')->nullable();
            // DATETIME, not TIMESTAMP: MariaDB's TIMESTAMP range ends in 2038. The
            // application writes UTC (config/app.php timezone).
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->unique(['id', 'store_id']);
            // The report reads one store's expenses by date, both ways: by the
            // day they were booked and by the period they are spread over.
            $table->index(['store_id', 'incurred_on']);
            $table->index(['store_id', 'period_start', 'period_end']);
            $table->index(['store_id', 'category_id']);

            $table->foreign('store_id')->references('id')->on('stores')->cascadeOnDelete();
            $table->foreign(['category_id', 'store_id'])
                ->references(['id', 'store_id'])->on('expense_categories')
                ->restrictOnDelete();
            $table->foreign('recorded_by')->references('id')->on('users')->nullOnDelete();
        });

        $this->addConstraints();
    }

    public function down(): void
    {
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('expense_categories');
    }

    /**
     * The invariants that have to hold for a seeder or a data fix too, which
     * is why they live in the database (CLAUDE.md section 7).
     */
    private function addConstraints(): void
    {
        DB::statement("
            ALTER TABLE expense_categories
            ADD CONSTRAINT expense_categories_status_valid
            CHECK (status IN ('ACTIVE', 'ARCHIVED'))
        ");

        // Zero is not an expense, and a negative one is a refund the project
        // has no policy for yet (CLAUDE.md section 15).
        DB::statement('
            ALTER TABLE expenses
            ADD CONSTRAINT expenses_amount_positive
            CHECK (total_amount > 0)
        ');

        DB::statement("
            ALTER TABLE expenses
            ADD CONSTRAINT expenses_currency_supported
            CHECK (currency = 'VND')
        ");

        // Both ends of a period or neither: half a period has no number of
        // days to divide by, so the allocation would have nothing to compute.
        DB::statement('
            ALTER TABLE expenses
            ADD CONSTRAINT expenses_period_complete
            CHECK ((period_start IS NULL) = (period_end IS NULL))
        ');

        DB::statement('
            ALTER TABLE expenses
            ADD CONSTRAINT expenses_period_ordered
            CHECK (period_end IS NULL OR period_end >= period_start)
        ');
    }
};
