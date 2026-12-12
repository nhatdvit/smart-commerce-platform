<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Modifier groups and options - "topping" as a shop says it.
 *
 * Designed in CLAUDE.md section 7 and deliberately left unbuilt until now:
 * `order_items.modifiers_total_amount` has been on the schema since
 * 2026_11_20_000100 so a line total stayed arithmetically complete, and the
 * menu, product and order responses all answered `modifier_groups: []`. This
 * is what fills them in.
 *
 * Conventions, all from the catalog migration this sits beside:
 *   - UUID primary keys written by the application as UUIDv7
 *   - store-scoped, with COMPOSITE foreign keys (child_id, store_id) ->
 *     parent (id, store_id), so a group from one store cannot be attached to
 *     another store's product whatever the application does
 *   - DATETIME in UTC; BIGINT whole dong, never a float
 *   - nothing is hard-deleted: a group or option is ARCHIVED, because an
 *     order that sold it has to stay readable
 *
 * Four decisions worth stating, because the code reads oddly without them:
 *
 * **How many may be chosen is one pair of numbers, not a type plus a flag.**
 * `min_select` / `max_select` express every shape a shop needs - a
 * required single choice is (1, 1), an optional "up to three" is (0, 3), a
 * required pair is (2, 2) - and "bắt buộc" is simply `min_select >= 1`.
 * A separate `is_required` column, or a `selection_type` enum, would be a
 * second way to say the same thing and the two would eventually disagree.
 *
 * **A price delta is never negative.** Same rule, and the same reason, as
 * `product_variants.base_price_amount`: a negative modifier is not a discount,
 * it is a mistake, and it would flow straight into an order total. A shop that
 * wants "ít đá, bớt 2.000đ" prices the dish lower and charges for the ice.
 *
 * **Options carry a cost price, like variants.** Without it, the moment a
 * topping earns revenue the margin on every line holding one is overstated -
 * which `OrderItem::lineProfit()` has carried a warning about since the order
 * migration. Nullable, and null means "nobody has said", never zero.
 *
 * **Running out is not the same as retiring.** `is_available` is this
 * morning's answer for an option the kitchen has run out of; `status` is the
 * lifecycle. Archiving a topping to mean "hết trứng hôm nay" would retire it
 * permanently, which is what ARCHIVED means everywhere else here.
 */
return new class extends Migration
{
    /** The catalog lifecycle, as the database sees it (see CatalogStatus). */
    private const string STATUSES = "'DRAFT', 'ACTIVE', 'ARCHIVED'";

    public function up(): void
    {
        Schema::create('modifier_groups', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('store_id');
            $table->string('name', 120);
            // The case-folded comparison key the application writes; see the
            // note on categories.name_key in the catalog migration.
            $table->string('name_key', 120);
            // What the customer is told to do: "Chọn 1 loại nhân", "Chọn tối
            // đa 3 topping". Presentation only - the numbers below decide.
            $table->string('help_text', 160)->nullable();
            $table->integer('min_select')->default(0);
            // Null means no ceiling: pick as many as the group offers.
            $table->integer('max_select')->nullable();
            $table->string('status', 20)->default('ACTIVE');
            $table->integer('sort_order')->default(0);
            // DATETIME, not TIMESTAMP: MariaDB's TIMESTAMP range ends in 2038. The
            // application writes UTC (config/app.php timezone).
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            // Target for the composite foreign keys below.
            $table->unique(['id', 'store_id']);
            $table->index(['store_id', 'status']);
            $table->index(['store_id', 'sort_order']);

            $table->foreign('store_id')->references('id')->on('stores')->cascadeOnDelete();
        });

        Schema::create('modifier_options', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('store_id');
            $table->uuid('modifier_group_id');
            $table->string('name', 120);
            $table->string('name_key', 120);
            // Added to the dish's unit price, per unit of the line. Whole
            // dong, never negative - see the note at the top.
            $table->bigInteger('price_delta_amount')->default(0);
            // What this topping costs the shop, nullable because "nobody has
            // said" is a real state and is not zero.
            $table->bigInteger('cost_price_amount')->nullable();
            $table->char('currency', 3)->default('VND');
            // Today's operational answer, not the lifecycle. See the top.
            $table->boolean('is_available')->default(true);
            $table->string('status', 20)->default('ACTIVE');
            $table->integer('sort_order')->default(0);
            // DATETIME, not TIMESTAMP: MariaDB's TIMESTAMP range ends in 2038. The
            // application writes UTC (config/app.php timezone).
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->unique(['id', 'store_id']);
            $table->index(['store_id', 'status']);
            $table->index(['modifier_group_id', 'sort_order']);

            $table->foreign('store_id')->references('id')->on('stores')->cascadeOnDelete();
            // An option is meaningless without its group, and a group is
            // archived rather than deleted, so cascade costs nothing here.
            $table->foreign(['modifier_group_id', 'store_id'])
                ->references(['id', 'store_id'])->on('modifier_groups')
                ->cascadeOnDelete();
        });

        Schema::create('product_modifier_groups', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('store_id');
            $table->uuid('product_id');
            $table->uuid('modifier_group_id');
            // Where this group sits among the product's others, so a dish can
            // ask for the filling before the extras.
            $table->integer('sort_order')->default(0);
            // DATETIME, not TIMESTAMP: MariaDB's TIMESTAMP range ends in 2038. The
            // application writes UTC (config/app.php timezone).
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            // One group is attached to a product once. Attaching it twice
            // would render it twice and count its minimum twice.
            $table->unique(['product_id', 'modifier_group_id']);
            $table->index(['product_id', 'sort_order']);
            $table->index('modifier_group_id');

            $table->foreign('store_id')->references('id')->on('stores')->cascadeOnDelete();
            $table->foreign(['product_id', 'store_id'])
                ->references(['id', 'store_id'])->on('products')
                ->cascadeOnDelete();
            $table->foreign(['modifier_group_id', 'store_id'])
                ->references(['id', 'store_id'])->on('modifier_groups')
                ->cascadeOnDelete();
        });

        /*
         * order_items gained no composite target of its own in
         * 2026_11_20_000100, because nothing pointed at it yet. The snapshot
         * table below does, so it needs one. `id` is already the primary key,
         * which makes this index trivially satisfiable - it exists to be the
         * foreign-key target that carries store_id across, exactly as
         * `orders (id, store_id)` does for order_items itself.
         */
        Schema::table('order_items', function (Blueprint $table): void {
            $table->unique(['id', 'store_id']);
        });

        Schema::create('order_item_modifiers', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('store_id');
            $table->uuid('order_item_id');
            // Kept for reporting. Nullable for the same reason order_items'
            // product_id is: the snapshot beside it is the authority, and the
            // line has to stay readable whatever becomes of the master row.
            $table->uuid('modifier_group_id')->nullable();
            $table->uuid('modifier_option_id')->nullable();
            // The snapshot. Renaming "Thêm trứng" tomorrow does not rewrite a
            // receipt from today (CLAUDE.md section 6).
            $table->string('group_name', 200);
            $table->string('option_name', 200);
            // Per unit of the parent line, not per order: a line of three
            // bánh mì each with an extra egg carries this once, times three.
            $table->bigInteger('unit_price_amount');
            $table->bigInteger('unit_cost_amount')->nullable();
            $table->char('currency', 3)->default('VND');
            $table->integer('sort_order')->default(0);
            // DATETIME, not TIMESTAMP: MariaDB's TIMESTAMP range ends in 2038. The
            // application writes UTC (config/app.php timezone).
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->index(['order_item_id', 'sort_order']);
            // The same topping cannot be on one line twice. MariaDB treats
            // every NULL in a UNIQUE index as distinct, which is right here:
            // were an option ever to go missing, two nameless rows would not
            // start colliding with each other.
            $table->unique(['order_item_id', 'modifier_option_id']);

            $table->foreign(['order_item_id', 'store_id'])
                ->references(['id', 'store_id'])->on('order_items')
                ->cascadeOnDelete();
            // restrictOnDelete, like order_items' own catalog references: an
            // order is financial history and must outlive any tidying up.
            $table->foreign(['modifier_group_id', 'store_id'])
                ->references(['id', 'store_id'])->on('modifier_groups')
                ->restrictOnDelete();
            $table->foreign(['modifier_option_id', 'store_id'])
                ->references(['id', 'store_id'])->on('modifier_options')
                ->restrictOnDelete();
        });

        $this->addConstraints();
    }

    public function down(): void
    {
        Schema::dropIfExists('order_item_modifiers');

        Schema::table('order_items', function (Blueprint $table): void {
            $table->dropUnique(['id', 'store_id']);
        });

        Schema::dropIfExists('product_modifier_groups');
        Schema::dropIfExists('modifier_options');
        Schema::dropIfExists('modifier_groups');
    }

    /**
     * CHECK constraints and the generated columns that stand in for partial
     * unique indexes (CLAUDE.md section 2, the MariaDB decision).
     *
     * They live in the same migration as the tables they protect, so no
     * environment can ever run without them, and they hold for a seeder or a
     * hand-written data fix as well as for the application.
     */
    private function addConstraints(): void
    {
        foreach (['modifier_groups', 'modifier_options'] as $table) {
            DB::statement(sprintf(
                'ALTER TABLE %s ADD CONSTRAINT %s_status_valid CHECK (status IN (%s))',
                $table,
                $table,
                self::STATUSES,
            ));
        }

        // The two numbers have to describe a choice somebody can actually
        // make. A maximum of zero is not an optional group, it is a group
        // nobody can pick from; a maximum below the minimum is unsatisfiable.
        DB::statement('
            ALTER TABLE modifier_groups
            ADD CONSTRAINT modifier_groups_selection_range_sane
            CHECK (
                min_select >= 0
                AND (max_select IS NULL OR max_select >= 1)
                AND (max_select IS NULL OR max_select >= min_select)
            )
        ');

        DB::statement('
            ALTER TABLE modifier_options
            ADD CONSTRAINT modifier_options_price_delta_nonnegative
            CHECK (price_delta_amount >= 0)
        ');

        DB::statement('
            ALTER TABLE modifier_options
            ADD CONSTRAINT modifier_options_cost_nonnegative
            CHECK (cost_price_amount IS NULL OR cost_price_amount >= 0)
        ');

        DB::statement("
            ALTER TABLE modifier_options
            ADD CONSTRAINT modifier_options_currency_supported
            CHECK (currency = 'VND')
        ");

        DB::statement('
            ALTER TABLE order_item_modifiers
            ADD CONSTRAINT order_item_modifiers_amounts_nonnegative
            CHECK (
                unit_price_amount >= 0
                AND (unit_cost_amount IS NULL OR unit_cost_amount >= 0)
            )
        ');

        DB::statement("
            ALTER TABLE order_item_modifiers
            ADD CONSTRAINT order_item_modifiers_currency_supported
            CHECK (currency = 'VND')
        ");

        // A snapshot with no name is unreadable, which defeats the point of
        // taking one.
        DB::statement("
            ALTER TABLE order_item_modifiers
            ADD CONSTRAINT order_item_modifiers_names_present
            CHECK (group_name <> '' AND option_name <> '')
        ");

        /*
         * Live names are unique; archived rows are excluded, so retiring a
         * group does not reserve its name forever. MariaDB has no partial
         * index, so "live" is carried by a STORED generated column that is
         * NULL for archived rows - a UNIQUE index ignores NULL. Same shape as
         * products.name_key_live in the catalog migration.
         */
        DB::statement("
            ALTER TABLE modifier_groups
            ADD COLUMN name_key_live VARCHAR(120)
            GENERATED ALWAYS AS (IF(status <> 'ARCHIVED', name_key, NULL)) STORED
        ");

        DB::statement('
            CREATE UNIQUE INDEX idx_modifier_groups_store_name_key_live
            ON modifier_groups (store_id, name_key_live)
        ');

        DB::statement("
            ALTER TABLE modifier_options
            ADD COLUMN name_key_live VARCHAR(120)
            GENERATED ALWAYS AS (IF(status <> 'ARCHIVED', name_key, NULL)) STORED
        ");

        // Unique within the group, not the store: two groups may both offer
        // "Thêm trứng", and they are different toppings at different prices.
        DB::statement('
            CREATE UNIQUE INDEX idx_modifier_options_group_name_key_live
            ON modifier_options (modifier_group_id, name_key_live)
        ');
    }
};
