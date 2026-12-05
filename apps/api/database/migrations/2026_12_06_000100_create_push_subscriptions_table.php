<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Devices that asked to be notified (Web Push).
 *
 * A staff row belongs to a user in a store; a customer row belongs to one
 * order, which is what lets a guest without an account be told about it.
 * `scope_key` is the store id or the order id accordingly: MariaDB does not
 * treat two NULLs as equal, so a unique key over the nullable columns would
 * let one device register twice.
 *
 * These rows are delivery addresses, not business records, so they go with
 * whatever they point at.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('push_subscriptions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('store_id');
            $table->string('audience', 16);
            $table->uuid('user_id')->nullable();
            $table->uuid('order_id')->nullable();
            $table->char('scope_key', 36);
            // The push service address the browser handed over.
            $table->string('endpoint', 1000);
            $table->char('endpoint_hash', 64);
            $table->string('public_key', 128);
            $table->string('auth_token', 64);
            // DATETIME, not TIMESTAMP: see the other migrations.
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->unique(['endpoint_hash', 'audience', 'scope_key'], 'push_subscriptions_device_unique');
            $table->index(['audience', 'scope_key']);

            $table->foreign('store_id')->references('id')->on('stores')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign(['order_id', 'store_id'])
                ->references(['id', 'store_id'])->on('orders')->cascadeOnDelete();
        });

        DB::statement("
            ALTER TABLE push_subscriptions
            ADD CONSTRAINT push_subscriptions_audience_known
            CHECK (audience IN ('STAFF', 'CUSTOMER'))
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('push_subscriptions');
    }
};
