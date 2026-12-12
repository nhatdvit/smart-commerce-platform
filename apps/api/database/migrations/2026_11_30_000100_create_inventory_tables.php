<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Inventory: units, ingredients, suppliers, purchase receipts and the ledger.
 *
 * Conventions follow the Catalog and Order migrations (CLAUDE.md section 7):
 * UUID primary keys from the application, UTC datetimes everywhere, composite
 * (id, store_id) foreign keys so a cross-store row is unrepresentable, and
 * CHECK constraints in raw SQL beside the tables they protect.
 *
 * Two deliberate departures, both approved on 2026-11-30 and recorded in
 * docs/specifications/open-decisions.md:
 *
 *  1. NUMERIC, not BIGINT, for quantities and unit costs. Money stays whole
 *     dong in BIGINT exactly as before - but a unit cost is a RATIO, not
 *     money. Seven kilos bought for 300.000d is 42.857,142857d per kilo, and
 *     rounding that to a whole dong at every movement makes the stored value
 *     of the shelf drift away from the ledger that produced it. The rounding
 *     happens once, at the boundary where a ratio becomes an amount someone
 *     is actually charged.
 *
 *  2. No non-negative CHECK on inventory_balances.quantity. Inventory here
 *     RECORDS, it does not block: an order is never refused for want of
 *     ingredients, so stock can legitimately go negative when a recipe is
 *     wrong or a delivery was not entered. Negative stock is a signal the
 *     shop needs to see, not a write the database should reject - refusing it
 *     would turn a bookkeeping gap into a failed sale.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->createUnits();
        $this->createIngredients();
        $this->createSuppliers();
        $this->createPurchaseReceipts();
        $this->createLedger();
        $this->addConstraints();
    }

    public function down(): void
    {
        /*
         * Dependency order, which is NOT the mirror of creation order.
         *
         * `ingredients` is created before `suppliers` but gains a foreign key
         * to it afterwards, so it has to be dropped BEFORE suppliers -
         * MariaDB refuses to drop a table another one still references.
         */
        Schema::dropIfExists('inventory_movements');
        Schema::dropIfExists('inventory_balances');
        Schema::dropIfExists('purchase_receipt_items');
        Schema::dropIfExists('purchase_receipts');
        Schema::dropIfExists('ingredient_unit_conversions');
        Schema::dropIfExists('ingredients');
        Schema::dropIfExists('suppliers');
        Schema::dropIfExists('ingredient_categories');
        Schema::dropIfExists('units');
    }

    /**
     * Units of measure.
     *
     * Global reference data, and the one table here without a store_id: a
     * kilogram means the same thing in every shop, and giving each store its
     * own copy would make "1kg" a different row per tenant for no gain.
     *
     * Conversion WITHIN a dimension is universal and lives here: 1 kg = 1000 g.
     * Conversion ACROSS dimensions is not - a tray holds thirty eggs, a tin of
     * condensed milk weighs 380 g, and neither is true of trays or tins in
     * general. Those live per ingredient in ingredient_unit_conversions.
     */
    private function createUnits(): void
    {
        Schema::create('units', function (Blueprint $table): void {
            $table->uuid('id');
            $table->primary('id');
            $table->string('code', 16);
            $table->string('name', 40);
            // MASS, VOLUME or COUNT. Each count unit is its own base: "quả"
            // and "cái" are both counts but are not interchangeable.
            $table->string('dimension', 10);
            $table->uuid('base_unit_id')->nullable();
            // How many base units one of these is. 1 for a base unit itself.
            $table->decimal('factor_to_base', 18, 6)->default(1);
            // DATETIME, not TIMESTAMP: MariaDB's TIMESTAMP range ends in 2038. The
            // application writes UTC (config/app.php timezone).
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->unique('code');
            $table->index('dimension');
            $table->foreign('base_unit_id')->references('id')->on('units')->restrictOnDelete();
        });
    }

    private function createIngredients(): void
    {
        Schema::create('ingredient_categories', function (Blueprint $table): void {
            $table->uuid('id');
            $table->primary('id');
            $table->uuid('store_id');
            $table->string('name', 120);
            $table->string('name_key', 120);
            $table->integer('sort_order')->default(0);
            // DATETIME, not TIMESTAMP: MariaDB's TIMESTAMP range ends in 2038. The
            // application writes UTC (config/app.php timezone).
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->unique(['store_id', 'name_key']);
            $table->unique(['id', 'store_id']);
            $table->foreign('store_id')->references('id')->on('stores')->cascadeOnDelete();
        });

        Schema::create('ingredients', function (Blueprint $table): void {
            $table->uuid('id');
            $table->primary('id');
            $table->uuid('store_id');
            $table->uuid('category_id')->nullable();
            // Human-facing code the shop writes on a shelf label.
            $table->string('code', 32);
            $table->string('name', 160);
            $table->string('name_key', 160);
            $table->text('description')->nullable();
            // RAW, SEMI_FINISHED, FINISHED, SEASONING, PACKAGING, CONSUMABLE
            $table->string('type', 20)->default('RAW');
            // The unit every movement is converted to before it is stored.
            $table->uuid('base_unit_id');
            // What this is normally bought in, for prefilling a receipt line.
            $table->uuid('purchase_unit_id')->nullable();
            $table->decimal('min_stock', 18, 4)->nullable();
            $table->decimal('max_stock', 18, 4)->nullable();
            $table->integer('shelf_life_days')->nullable();
            $table->string('storage_condition', 60)->nullable();
            $table->uuid('default_supplier_id')->nullable();
            $table->string('image_url', 500)->nullable();
            $table->string('status', 20)->default('ACTIVE');
            // DATETIME, not TIMESTAMP: MariaDB's TIMESTAMP range ends in 2038. The
            // application writes UTC (config/app.php timezone).
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            // Archived rows keep their code, so the uniqueness rule has to
            // tolerate them - same shape as the catalog's partial indexes.
            $table->unique(['id', 'store_id']);
            $table->index(['store_id', 'status']);
            $table->index(['store_id', 'category_id']);

            $table->foreign('store_id')->references('id')->on('stores')->cascadeOnDelete();
            $table->foreign(['category_id', 'store_id'])
                ->references(['id', 'store_id'])->on('ingredient_categories')->restrictOnDelete();
            $table->foreign('base_unit_id')->references('id')->on('units')->restrictOnDelete();
            $table->foreign('purchase_unit_id')->references('id')->on('units')->restrictOnDelete();
        });

        /**
         * Per-ingredient conversions the universal table cannot express.
         *
         * One tray of eggs is thirty eggs; one tin of condensed milk is 380 g.
         * Both cross a dimension boundary, and both are facts about that
         * ingredient rather than about trays or tins.
         */
        Schema::create('ingredient_unit_conversions', function (Blueprint $table): void {
            $table->uuid('id');
            $table->primary('id');
            $table->uuid('store_id');
            $table->uuid('ingredient_id');
            $table->uuid('from_unit_id');
            // How many of the ingredient's BASE unit one from_unit holds.
            $table->decimal('base_quantity', 18, 6);
            // DATETIME, not TIMESTAMP: MariaDB's TIMESTAMP range ends in 2038. The
            // application writes UTC (config/app.php timezone).
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->unique(['ingredient_id', 'from_unit_id']);
            $table->foreign('store_id')->references('id')->on('stores')->cascadeOnDelete();
            $table->foreign(['ingredient_id', 'store_id'])
                ->references(['id', 'store_id'])->on('ingredients')->cascadeOnDelete();
            $table->foreign('from_unit_id')->references('id')->on('units')->restrictOnDelete();
        });
    }

    private function createSuppliers(): void
    {
        Schema::create('suppliers', function (Blueprint $table): void {
            $table->uuid('id');
            $table->primary('id');
            $table->uuid('store_id');
            $table->string('code', 32);
            $table->string('name', 160);
            $table->string('name_key', 160);
            $table->string('phone', 20)->nullable();
            $table->string('email', 254)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('contact_name', 120)->nullable();
            $table->text('note')->nullable();
            $table->string('status', 20)->default('ACTIVE');
            // DATETIME, not TIMESTAMP: MariaDB's TIMESTAMP range ends in 2038. The
            // application writes UTC (config/app.php timezone).
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->unique(['id', 'store_id']);
            $table->index(['store_id', 'status']);
            $table->foreign('store_id')->references('id')->on('stores')->cascadeOnDelete();
        });

        // Added once ingredients and suppliers both exist, because each
        // references the other's table.
        Schema::table('ingredients', function (Blueprint $table): void {
            $table->foreign(['default_supplier_id', 'store_id'])
                ->references(['id', 'store_id'])->on('suppliers')->restrictOnDelete();
        });
    }

    /**
     * Goods receiving.
     *
     * A receipt is a DRAFT until it is POSTED, and only posting moves stock or
     * changes a cost. A posted receipt is never edited in place: the amounts
     * on it are what the shop actually paid, and correcting them means a
     * reversing entry, not an UPDATE (CLAUDE.md section 7).
     */
    private function createPurchaseReceipts(): void
    {
        Schema::create('purchase_receipts', function (Blueprint $table): void {
            $table->uuid('id');
            $table->primary('id');
            $table->uuid('store_id');
            $table->string('code', 32);
            $table->uuid('supplier_id')->nullable();
            $table->string('status', 20)->default('DRAFT');
            $table->dateTime('purchased_at')->nullable();
            $table->dateTime('received_at')->nullable();
            $table->dateTime('posted_at')->nullable();
            $table->uuid('posted_by')->nullable();
            // Whole dong: these are amounts the shop paid, not ratios.
            $table->bigInteger('subtotal_amount')->default(0);
            $table->bigInteger('discount_amount')->default(0);
            // Freight and handling, spread across the lines when posted.
            $table->bigInteger('shipping_amount')->default(0);
            $table->bigInteger('total_amount')->default(0);
            $table->char('currency', 3)->default('VND');
            $table->string('invoice_image_url', 500)->nullable();
            $table->text('note')->nullable();
            // DATETIME, not TIMESTAMP: MariaDB's TIMESTAMP range ends in 2038. The
            // application writes UTC (config/app.php timezone).
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->unique(['store_id', 'code']);
            $table->unique(['id', 'store_id']);
            $table->index(['store_id', 'status', 'received_at']);

            $table->foreign('store_id')->references('id')->on('stores')->cascadeOnDelete();
            $table->foreign(['supplier_id', 'store_id'])
                ->references(['id', 'store_id'])->on('suppliers')->restrictOnDelete();
            $table->foreign('posted_by')->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('purchase_receipt_items', function (Blueprint $table): void {
            $table->uuid('id');
            $table->primary('id');
            $table->uuid('store_id');
            $table->uuid('receipt_id');
            $table->uuid('ingredient_id');
            // As entered: a quantity in the unit the invoice used.
            $table->decimal('quantity', 18, 4);
            $table->uuid('unit_id');
            // Dong per purchase unit. A ratio, so NUMERIC.
            $table->decimal('unit_price', 18, 6);
            $table->bigInteger('line_total_amount');
            // The same quantity in the ingredient's base unit, resolved at
            // post time so a later change to a conversion cannot rewrite
            // history.
            $table->decimal('base_quantity', 18, 4)->nullable();
            // Line total plus its share of shipping, which is what actually
            // enters the weighted average.
            $table->bigInteger('landed_cost_amount')->nullable();
            $table->integer('sort_order')->default(0);
            // DATETIME, not TIMESTAMP: MariaDB's TIMESTAMP range ends in 2038. The
            // application writes UTC (config/app.php timezone).
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->index(['store_id', 'ingredient_id']);
            $table->index(['receipt_id', 'sort_order']);

            $table->foreign('store_id')->references('id')->on('stores')->cascadeOnDelete();
            $table->foreign(['receipt_id', 'store_id'])
                ->references(['id', 'store_id'])->on('purchase_receipts')->cascadeOnDelete();
            $table->foreign(['ingredient_id', 'store_id'])
                ->references(['id', 'store_id'])->on('ingredients')->restrictOnDelete();
            $table->foreign('unit_id')->references('id')->on('units')->restrictOnDelete();
        });
    }

    /**
     * The ledger and the running balance.
     *
     * `inventory_movements` is append-only and is the authority: the balance
     * is a cache of it, kept in the same transaction. A correction is another
     * movement, never an UPDATE of an old one, so the shelf can always be
     * explained by replaying the rows that produced it.
     */
    private function createLedger(): void
    {
        Schema::create('inventory_balances', function (Blueprint $table): void {
            $table->uuid('ingredient_id');
            $table->primary('ingredient_id');
            $table->uuid('store_id');
            // Signed on purpose: see the class docblock.
            $table->decimal('quantity', 18, 4)->default(0);
            // Whole dong value of what is on the shelf.
            $table->bigInteger('value_amount')->default(0);
            // Moving weighted average, in dong per base unit. A ratio.
            $table->decimal('average_unit_cost', 18, 6)->default(0);
            $table->dateTime('updated_at')->useCurrent();

            $table->unique(['ingredient_id', 'store_id']);
            $table->index(['store_id', 'quantity']);

            $table->foreign('store_id')->references('id')->on('stores')->cascadeOnDelete();
            $table->foreign(['ingredient_id', 'store_id'])
                ->references(['id', 'store_id'])->on('ingredients')->cascadeOnDelete();
        });

        Schema::create('inventory_movements', function (Blueprint $table): void {
            $table->uuid('id');
            $table->primary('id');
            $table->uuid('store_id');
            $table->uuid('ingredient_id');
            // PURCHASE_IN, SALE_OUT, WASTE_OUT, ADJUSTMENT_IN, ADJUSTMENT_OUT,
            // PRODUCTION_IN, PRODUCTION_OUT, RETURN_IN, RETURN_OUT
            $table->string('type', 20);
            // Signed: positive adds to the shelf, negative takes from it. One
            // signed column rather than a quantity plus a direction flag, so
            // the sum of this column IS the balance and the two cannot
            // disagree.
            $table->decimal('quantity', 18, 4);
            $table->decimal('unit_cost', 18, 6);
            $table->bigInteger('total_cost_amount');
            // The balance after this row, so a ledger page needs no window
            // function to show a running total.
            $table->decimal('balance_after', 18, 4);
            $table->decimal('average_unit_cost_after', 18, 6);
            // What caused it: 'purchase_receipt', 'order', 'stocktake'...
            $table->string('reference_type', 40)->nullable();
            $table->string('reference_id', 64)->nullable();
            $table->uuid('actor_id')->nullable();
            $table->text('note')->nullable();
            $table->dateTime('occurred_at');
            $table->dateTime('created_at')->useCurrent();

            $table->index(['store_id', 'ingredient_id', 'occurred_at']);
            $table->index(['store_id', 'type', 'occurred_at']);
            $table->index(['reference_type', 'reference_id']);

            $table->foreign('store_id')->references('id')->on('stores')->cascadeOnDelete();
            $table->foreign(['ingredient_id', 'store_id'])
                ->references(['id', 'store_id'])->on('ingredients')->restrictOnDelete();
            $table->foreign('actor_id')->references('id')->on('users')->nullOnDelete();
        });
    }

    /**
     * CHECK constraints and partial indexes.
     *
     * The schema builder expresses neither, so this is the raw SQL CLAUDE.md
     * section 7 allows. They sit in the same migration as the tables, so no
     * environment can run without them.
     */
    private function addConstraints(): void
    {
        DB::statement("
            ALTER TABLE units ADD CONSTRAINT units_dimension_valid
            CHECK (dimension IN ('MASS', 'VOLUME', 'COUNT'))
        ");

        // A base unit has no parent and a factor of exactly 1; a derived unit
        // has both. Neither half is meaningful without the other.
        DB::statement('
            ALTER TABLE units ADD CONSTRAINT units_base_is_consistent
            CHECK (
                (base_unit_id IS NULL AND factor_to_base = 1)
                OR (base_unit_id IS NOT NULL AND factor_to_base > 0)
            )
        ');

        DB::statement("
            ALTER TABLE ingredients ADD CONSTRAINT ingredients_type_valid
            CHECK (type IN (
                'RAW', 'SEMI_FINISHED', 'FINISHED',
                'SEASONING', 'PACKAGING', 'CONSUMABLE'
            ))
        ");

        DB::statement("
            ALTER TABLE ingredients ADD CONSTRAINT ingredients_status_valid
            CHECK (status IN ('ACTIVE', 'ARCHIVED'))
        ");

        // Stock thresholds are quantities on a shelf, never negative, and a
        // maximum below its minimum is a data-entry slip rather than a policy.
        DB::statement('
            ALTER TABLE ingredients ADD CONSTRAINT ingredients_stock_bounds_sane
            CHECK (
                (min_stock IS NULL OR min_stock >= 0)
                AND (max_stock IS NULL OR max_stock >= 0)
                AND (min_stock IS NULL OR max_stock IS NULL OR max_stock >= min_stock)
            )
        ');

        DB::statement('
            ALTER TABLE ingredients ADD CONSTRAINT ingredients_shelf_life_positive
            CHECK (shelf_life_days IS NULL OR shelf_life_days > 0)
        ');

        // A name is unique among the ingredients a shop is still using;
        // archived rows keep theirs so old receipts still read correctly.
        // MariaDB has no partial index, so "still using" is a stored generated
        // column that is NULL once the row is archived, and a UNIQUE index
        // ignores NULL rows.
        DB::statement("
            ALTER TABLE ingredients
            ADD COLUMN name_key_live VARCHAR(160)
            GENERATED ALWAYS AS (IF(status <> 'ARCHIVED', name_key, NULL)) STORED,
            ADD COLUMN code_live VARCHAR(32)
            GENERATED ALWAYS AS (IF(status <> 'ARCHIVED', code, NULL)) STORED
        ");

        DB::statement('
            CREATE UNIQUE INDEX ingredients_name_unique_active
            ON ingredients (store_id, name_key_live)
        ');

        DB::statement('
            CREATE UNIQUE INDEX ingredients_code_unique_active
            ON ingredients (store_id, code_live)
        ');

        DB::statement('
            ALTER TABLE ingredient_unit_conversions
            ADD CONSTRAINT ingredient_conversions_positive
            CHECK (base_quantity > 0)
        ');

        DB::statement("
            ALTER TABLE suppliers ADD CONSTRAINT suppliers_status_valid
            CHECK (status IN ('ACTIVE', 'ARCHIVED'))
        ");

        // Same rule as ingredients: a supplier code is unique among the ones a
        // shop still uses, and archived rows keep theirs.
        DB::statement("
            ALTER TABLE suppliers
            ADD COLUMN code_live VARCHAR(32)
            GENERATED ALWAYS AS (IF(status <> 'ARCHIVED', code, NULL)) STORED
        ");

        DB::statement('
            CREATE UNIQUE INDEX suppliers_code_unique_active
            ON suppliers (store_id, code_live)
        ');

        DB::statement("
            ALTER TABLE purchase_receipts ADD CONSTRAINT purchase_receipts_status_valid
            CHECK (status IN ('DRAFT', 'POSTED', 'CANCELLED'))
        ");

        DB::statement("
            ALTER TABLE purchase_receipts ADD CONSTRAINT purchase_receipts_currency_supported
            CHECK (currency = 'VND')
        ");

        // What the shop paid, and the arithmetic that ties the figures
        // together. The same rule the application enforces, held here so a
        // seeder or a hand-written fix cannot write an incoherent receipt.
        DB::statement('
            ALTER TABLE purchase_receipts ADD CONSTRAINT purchase_receipts_amounts_nonnegative
            CHECK (
                subtotal_amount >= 0 AND discount_amount >= 0
                AND shipping_amount >= 0 AND total_amount >= 0
            )
        ');

        DB::statement('
            ALTER TABLE purchase_receipts ADD CONSTRAINT purchase_receipts_total_balances
            CHECK (total_amount = subtotal_amount - discount_amount + shipping_amount)
        ');

        // Posting is the moment stock moves, so the two facts travel together.
        DB::statement("
            ALTER TABLE purchase_receipts ADD CONSTRAINT purchase_receipts_posted_has_timestamp
            CHECK (
                (status = 'POSTED' AND posted_at IS NOT NULL)
                OR (status <> 'POSTED' AND posted_at IS NULL)
            )
        ");

        DB::statement('
            ALTER TABLE purchase_receipt_items ADD CONSTRAINT purchase_receipt_items_quantity_positive
            CHECK (quantity > 0)
        ');

        DB::statement('
            ALTER TABLE purchase_receipt_items ADD CONSTRAINT purchase_receipt_items_price_nonnegative
            CHECK (unit_price >= 0 AND line_total_amount >= 0)
        ');

        DB::statement("
            ALTER TABLE inventory_movements ADD CONSTRAINT inventory_movements_type_valid
            CHECK (type IN (
                'PURCHASE_IN', 'PRODUCTION_IN', 'ADJUSTMENT_IN', 'RETURN_IN',
                'SALE_OUT', 'WASTE_OUT', 'PRODUCTION_OUT', 'ADJUSTMENT_OUT', 'RETURN_OUT'
            ))
        ");

        // The sign has to agree with the name. A PURCHASE_IN of -5 would
        // balance the ledger arithmetic while making the history unreadable.
        DB::statement("
            ALTER TABLE inventory_movements ADD CONSTRAINT inventory_movements_sign_matches_type
            CHECK (
                (type LIKE '%\\_IN' AND quantity > 0)
                OR (type LIKE '%\\_OUT' AND quantity < 0)
            )
        ");

        DB::statement('
            ALTER TABLE inventory_movements ADD CONSTRAINT inventory_movements_unit_cost_nonnegative
            CHECK (unit_cost >= 0)
        ');

        // Deliberately absent: a non-negative CHECK on inventory_balances.
        // See the class docblock - stock is allowed to go negative because
        // ordering is never blocked for want of ingredients, and a negative
        // balance is the signal that a recipe or a delivery entry is wrong.
        DB::statement('
            ALTER TABLE inventory_balances ADD CONSTRAINT inventory_balances_cost_nonnegative
            CHECK (average_unit_cost >= 0)
        ');
    }
};
