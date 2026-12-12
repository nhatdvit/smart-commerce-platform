<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Lets staff credit points by hand: a third ledger row type, `ADJUST`.
 *
 * Positive only - a manual grant, never a deduction. It carries no payment and
 * no reward, but always names who did it and why, since nothing else vouches
 * for points that no order earned. The three CHECK constraints from the
 * original migration are replaced; no data changes, and the one-EARN-per-payment
 * unique index is untouched (ADJUST rows have a NULL earn_flag).
 */
return new class extends Migration
{
    private const array CONSTRAINTS = [
        'loyalty_ledger_entries_type_valid',
        'loyalty_ledger_entries_sign_matches_type',
        'loyalty_ledger_entries_fields_match_type',
    ];

    public function up(): void
    {
        $this->dropConstraints();

        DB::statement("ALTER TABLE loyalty_ledger_entries ADD CONSTRAINT loyalty_ledger_entries_type_valid
            CHECK (type IN ('EARN', 'REDEEM', 'ADJUST'))");

        DB::statement("ALTER TABLE loyalty_ledger_entries ADD CONSTRAINT loyalty_ledger_entries_sign_matches_type
            CHECK ((type IN ('EARN', 'ADJUST') AND points > 0) OR (type = 'REDEEM' AND points < 0))");

        DB::statement("ALTER TABLE loyalty_ledger_entries ADD CONSTRAINT loyalty_ledger_entries_fields_match_type
            CHECK (
                (type = 'EARN' AND payment_id IS NOT NULL AND reward_id IS NULL)
                OR (type = 'REDEEM' AND reward_id IS NOT NULL AND payment_id IS NULL AND actor_id IS NOT NULL)
                OR (type = 'ADJUST' AND payment_id IS NULL AND reward_id IS NULL
                    AND actor_id IS NOT NULL AND note IS NOT NULL)
            )");
    }

    /**
     * Restores the two-type constraints. Deliberately fails while any ADJUST row
     * exists: rolling back must never silently orphan recorded points.
     */
    public function down(): void
    {
        $this->dropConstraints();

        DB::statement("ALTER TABLE loyalty_ledger_entries ADD CONSTRAINT loyalty_ledger_entries_type_valid
            CHECK (type IN ('EARN', 'REDEEM'))");

        DB::statement("ALTER TABLE loyalty_ledger_entries ADD CONSTRAINT loyalty_ledger_entries_sign_matches_type
            CHECK ((type = 'EARN' AND points > 0) OR (type = 'REDEEM' AND points < 0))");

        DB::statement("ALTER TABLE loyalty_ledger_entries ADD CONSTRAINT loyalty_ledger_entries_fields_match_type
            CHECK (
                (type = 'EARN' AND payment_id IS NOT NULL AND reward_id IS NULL)
                OR (type = 'REDEEM' AND reward_id IS NOT NULL AND payment_id IS NULL AND actor_id IS NOT NULL)
            )");
    }

    private function dropConstraints(): void
    {
        foreach (self::CONSTRAINTS as $name) {
            DB::statement("ALTER TABLE loyalty_ledger_entries DROP CONSTRAINT {$name}");
        }
    }
};
