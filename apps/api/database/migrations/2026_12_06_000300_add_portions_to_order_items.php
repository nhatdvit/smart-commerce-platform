<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Which menu item a line was sold from, and how many of today's portions it
 * took off the count.
 *
 * Placing an order takes portions off `menu_items.available_quantity`, and an
 * order that is cancelled or expires must hand back exactly those - no more,
 * no fewer. Neither fact can be read back from what is already stored:
 *
 *   - the line keeps `product_variant_id`, not the menu item, and a variant can
 *     sit on more than one menu;
 *   - an uncounted item (a bottled drink) takes nothing, so `quantity` is not
 *     the number to give back.
 *
 * So the line records both, at the moment it takes them. `portions_taken` goes
 * back to zero once they are returned, which is what makes a second release a
 * no-op rather than a second refund of the same portions.
 *
 * Both are safe for the release before this one: nullable and defaulted, so
 * an old build keeps inserting lines that simply take nothing. Every order
 * placed before this migration has `portions_taken = 0`, which is true - no
 * portion was ever taken for it, so none is owed back.
 *
 * `menu_items` gains `UNIQUE (id, store_id)` only to be the target of the
 * composite foreign key, the same pattern the product and variant references
 * use, so a line can never point at another store's menu item.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('menu_items', function (Blueprint $table): void {
            $table->unique(['id', 'store_id'], 'menu_items_id_store_unique');
        });

        Schema::table('order_items', function (Blueprint $table): void {
            $table->uuid('menu_item_id')->nullable()->after('product_variant_id');
            $table->unsignedInteger('portions_taken')->default(0)->after('quantity');

            $table->index(['menu_item_id', 'store_id'], 'order_items_menu_item_store_index');
            // MATCH SIMPLE: a null menu_item_id satisfies the constraint, which
            // is what every line placed before this migration has.
            $table->foreign(['menu_item_id', 'store_id'], 'order_items_menu_item_store_foreign')
                ->references(['id', 'store_id'])->on('menu_items')
                ->restrictOnDelete();
        });

        // A line can never claim to have taken more portions than it ordered.
        DB::statement('
            ALTER TABLE order_items
            ADD CONSTRAINT order_items_portions_within_quantity
            CHECK (portions_taken <= quantity)
        ');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE order_items DROP CONSTRAINT order_items_portions_within_quantity');

        Schema::table('order_items', function (Blueprint $table): void {
            $table->dropForeign('order_items_menu_item_store_foreign');
            $table->dropIndex('order_items_menu_item_store_index');
            $table->dropColumn(['menu_item_id', 'portions_taken']);
        });

        Schema::table('menu_items', function (Blueprint $table): void {
            $table->dropUnique('menu_items_id_store_unique');
        });
    }
};
