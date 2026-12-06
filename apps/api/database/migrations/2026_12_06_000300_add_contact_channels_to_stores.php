<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * How to reach the shop: the channels a Vietnamese food shop is actually
 * contacted through, next to the `phone` and `address` `stores` already has.
 *
 * Columns rather than a JSON blob or a key/value table, because the set is
 * small, fixed and each one is validated differently - and because a column
 * can carry a CHECK constraint, which is what keeps a link that is not a link
 * out of the table (see below). A sixth channel is a migration, not a schema
 * redesign.
 *
 * ## Why every link is stored as a full URL
 *
 * `zalo` is the awkward one: shops think of it as a phone number, Zalo itself
 * addresses both numbers (`zalo.me/0901234567`) and groups (`zalo.me/g/...`).
 * Storing "a number, or a link, or a username" would leave every reader
 * guessing which it got and building a URL from it - and a storefront that
 * builds an `href` out of a guess is one bad value away from rendering
 * `javascript:...`. So all five are URLs, and all five are checked here:
 *
 *   col IS NULL OR col REGEXP '^https?://'
 *
 * That is a schema-level guarantee that nothing in this table can ever become
 * a dangerous `href`, independent of whichever Form Request wrote it. The
 * admin form explains the shape per channel, which is where that belongs.
 *
 * `address_note` is for the part of finding a shop that an address line does
 * not carry - "hẻm 42, cạnh trường tiểu học" - and is plain text, never a link.
 */
return new class extends Migration
{
    /** The five link columns, each holding an absolute http(s) URL or NULL. */
    private const array LINK_COLUMNS = [
        'facebook_url',
        'zalo_url',
        'tiktok_url',
        'instagram_url',
        'youtube_url',
    ];

    public function up(): void
    {
        Schema::table('stores', function (Blueprint $table): void {
            // Contact, beside the phone this table already has.
            $table->string('email', 255)->nullable()->after('address');
            // How to get there, beside `address`. Not a link.
            $table->string('address_note', 500)->nullable()->after('email');

            foreach (self::LINK_COLUMNS as $column) {
                $table->string($column, 255)->nullable();
            }
        });

        foreach (self::LINK_COLUMNS as $column) {
            // Scheme enforced in the database, not only in the Form Request:
            // every one of these is rendered as an href by the storefront.
            DB::statement("
                ALTER TABLE stores
                ADD CONSTRAINT stores_{$column}_scheme
                CHECK ({$column} IS NULL OR {$column} REGEXP '^https?://')
            ");
        }
    }

    public function down(): void
    {
        foreach (self::LINK_COLUMNS as $column) {
            DB::statement("ALTER TABLE stores DROP CONSTRAINT stores_{$column}_scheme");
        }

        Schema::table('stores', function (Blueprint $table): void {
            $table->dropColumn([...self::LINK_COLUMNS, 'address_note', 'email']);
        });
    }
};
