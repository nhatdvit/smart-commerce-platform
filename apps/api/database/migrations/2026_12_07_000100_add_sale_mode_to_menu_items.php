<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * How a dish is sold: from today's tray, or to order with notice.
 *
 * A breakfast shop sells two different things from one menu. Bánh mì is made
 * in the morning and sold until the tray is empty - that is what
 * `available_quantity` has always counted. Chả ốc and chả tôm are sold every
 * day of the year and never from a tray: they are made for the customer who
 * ordered them, which takes two days' notice. Before this column the menu
 * could only say the first kind, so the second had to pretend to be a dish
 * with portions left, and a customer could buy one for breakfast tomorrow.
 *
 *   - `TODAY`    - on today's menu, counted in portions, collected today.
 *   - `PREORDER` - always orderable, `preorder_lead_days` days of notice,
 *                  no portion count.
 *
 * `preorder_lead_days` is a MINIMUM notice in whole days, read in the store's
 * own timezone (CLAUDE.md section 6), and is meaningless for a `TODAY` item -
 * hence the second constraint rather than a nullable column nobody checks.
 *
 * The third constraint is the one that keeps the books honest: today's
 * portions are today's, and a dish collected in two days cannot take one off
 * this morning's count. Per-day capacity for preorders would need a table of
 * its own and a decision this project has not made (CLAUDE.md section 15), so
 * a preorder item is uncounted and the constraint says so out loud.
 *
 * Safe for the release before this one: every existing row is `TODAY` with no
 * notice, which is exactly what it was.
 */
return new class extends Migration
{
    /** A notice longer than this is a mistake, not a policy. Matches the domain. */
    private const int MAX_LEAD_DAYS = 30;

    public function up(): void
    {
        Schema::table('menu_items', function (Blueprint $table): void {
            $table->string('sale_mode', 20)->default('TODAY')->after('is_available');
            $table->unsignedSmallInteger('preorder_lead_days')->nullable()->after('sale_mode');
        });

        DB::statement("
            ALTER TABLE menu_items
            ADD CONSTRAINT menu_items_sale_mode_valid
            CHECK (sale_mode IN ('TODAY', 'PREORDER'))
        ");

        DB::statement(sprintf("
            ALTER TABLE menu_items
            ADD CONSTRAINT menu_items_preorder_notice_matches_mode
            CHECK (
                (sale_mode = 'PREORDER' AND preorder_lead_days BETWEEN 1 AND %d)
                OR (sale_mode = 'TODAY' AND preorder_lead_days IS NULL)
            )
        ", self::MAX_LEAD_DAYS));

        DB::statement("
            ALTER TABLE menu_items
            ADD CONSTRAINT menu_items_preorder_is_uncounted
            CHECK (
                sale_mode <> 'PREORDER'
                OR (available_quantity IS NULL AND daily_capacity IS NULL)
            )
        ");
    }

    public function down(): void
    {
        foreach ([
            'menu_items_preorder_is_uncounted',
            'menu_items_preorder_notice_matches_mode',
            'menu_items_sale_mode_valid',
        ] as $constraint) {
            DB::statement('ALTER TABLE menu_items DROP CONSTRAINT '.$constraint);
        }

        Schema::table('menu_items', function (Blueprint $table): void {
            $table->dropColumn(['sale_mode', 'preorder_lead_days']);
        });
    }
};
