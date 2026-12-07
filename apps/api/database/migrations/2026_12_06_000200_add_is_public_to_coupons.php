<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Whether a code is advertised to customers, or handed out one at a time.
 *
 * The storefront's "Ưu đãi" tab lists codes a customer can simply take. Not
 * every code belongs there: an apology code sent to one person, a code
 * printed on a flyer for one street, a partner's code - listing those would
 * hand everybody a discount meant for somebody. So a code is private until an
 * operator deliberately says otherwise, and that is what this column holds.
 *
 * Default false, including for every code that already exists: they were
 * created when there was no public list, so nobody agreed to advertise them.
 *
 * It is intent only, exactly like `status`. Whether a listed code actually
 * appears also depends on its dates and its counter - that is
 * `CouponAvailability`, derived on every read - so this column never means
 * "visible right now".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('coupons', function (Blueprint $table): void {
            $table->boolean('is_public')->default(false)->after('status');

            // The public list asks one question - this store's advertised,
            // switched-on codes - and this is that question as an index. The
            // existing (store_id, status) index cannot serve it without
            // reading every active code of the store.
            $table->index(['store_id', 'is_public', 'status'], 'coupons_store_public_status_index');
        });
    }

    public function down(): void
    {
        Schema::table('coupons', function (Blueprint $table): void {
            $table->dropIndex('coupons_store_public_status_index');
            $table->dropColumn('is_public');
        });
    }
};
