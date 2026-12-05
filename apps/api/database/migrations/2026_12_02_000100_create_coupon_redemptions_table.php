<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The log behind `coupons.redeemed_count`: which order used which code, and
 * for how much.
 *
 * A cancelled or expired order gives its use back. The row is kept and marked
 * `released_at` rather than deleted, because what happened to a discount is
 * part of the order's history (CLAUDE.md section 7).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coupon_redemptions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('store_id');
            $table->uuid('coupon_id');
            $table->uuid('order_id');
            // Snapshot: the receipt names the code as it was typed.
            $table->string('code', 32);
            $table->bigInteger('discount_amount');
            $table->dateTime('released_at')->nullable();
            // DATETIME, not TIMESTAMP: MariaDB's TIMESTAMP range ends in 2038. The
            // application writes UTC (config/app.php timezone).
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            // One code per order.
            $table->unique('order_id');
            $table->index(['store_id', 'coupon_id']);

            // Composite keys, so a redemption can never cross stores.
            $table->foreign(['coupon_id', 'store_id'])
                ->references(['id', 'store_id'])->on('coupons')->restrictOnDelete();
            $table->foreign(['order_id', 'store_id'])
                ->references(['id', 'store_id'])->on('orders')->restrictOnDelete();
        });

        DB::statement('
            ALTER TABLE coupon_redemptions
            ADD CONSTRAINT coupon_redemptions_discount_nonnegative
            CHECK (discount_amount >= 0)
        ');
    }

    public function down(): void
    {
        Schema::dropIfExists('coupon_redemptions');
    }
};
