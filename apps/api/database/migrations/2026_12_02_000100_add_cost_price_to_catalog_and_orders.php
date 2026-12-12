<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Giá vốn: what a dish costs the shop, and what it cost the day it was sold.
 *
 * Two columns, and the difference between them is the whole point:
 *
 *   - `product_variants.cost_price_amount` is MASTER DATA. It is today's cost
 *     of making one portion, and it changes whenever the shop's buying prices
 *     change. Nothing historical may be derived from it.
 *   - `order_items.unit_cost_amount` is a SNAPSHOT, taken at checkout beside
 *     the price snapshot that already lives in that row. A receipt from last
 *     week must keep reporting last week's margin even after pork goes up
 *     twenty per cent (CLAUDE.md section 6: an order line is immutable).
 *
 * Both are NULLABLE, and that is deliberate. "Nobody has said what this costs"
 * is a real state, and it is not zero: a zero cost reads as a hundred per cent
 * margin, which is the one answer a profit report must never invent. Every
 * reader of these columns has to treat NULL as unknown and say so - see
 * `ComposeProfitReport` and the coverage figure it returns.
 *
 * Note for the roadmap (docs/specifications/inventory-costing-phase0.md §10):
 * the cost here is entered by hand. When Phase 2 lands recipes, the recipe
 * engine computes the same column from ingredients and moving-average cost,
 * and the snapshot on the order line does not change at all. That is why the
 * snapshot is taken from the variant rather than from a recipe id.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_variants', function (Blueprint $table): void {
            // Nullable, no default: an unpriced cost must not read as free.
            $table->bigInteger('cost_price_amount')->nullable()->after('base_price_amount');
        });

        Schema::table('order_items', function (Blueprint $table): void {
            $table->bigInteger('unit_cost_amount')->nullable()->after('unit_price_amount');
        });

        DB::statement('
            ALTER TABLE product_variants
            ADD CONSTRAINT product_variants_cost_price_nonnegative
            CHECK (cost_price_amount IS NULL OR cost_price_amount >= 0)
        ');

        DB::statement('
            ALTER TABLE order_items
            ADD CONSTRAINT order_items_unit_cost_nonnegative
            CHECK (unit_cost_amount IS NULL OR unit_cost_amount >= 0)
        ');

        /*
         * Every figure in the profit report is "orders placed between these
         * two instants", and `orders` had no index on placed_at at all - only
         * (store_id, created_at) and (store_id, status). The admin order list
         * already filters on placed_at too (see EloquentOrderRepository), so
         * this index pays for itself twice.
         *
         * MariaDB indexes the NULL placed_at rows too - orders still waiting
         * for a transfer - which costs space but not correctness: a window
         * query never matches a NULL placed_at.
         */
        DB::statement('
            CREATE INDEX orders_store_placed_at_index
            ON orders (store_id, placed_at)
        ');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS orders_store_placed_at_index ON orders');
        DB::statement('ALTER TABLE order_items DROP CONSTRAINT IF EXISTS order_items_unit_cost_nonnegative');
        DB::statement('ALTER TABLE product_variants DROP CONSTRAINT IF EXISTS product_variants_cost_price_nonnegative');

        Schema::table('order_items', function (Blueprint $table): void {
            $table->dropColumn('unit_cost_amount');
        });

        Schema::table('product_variants', function (Blueprint $table): void {
            $table->dropColumn('cost_price_amount');
        });
    }
};
