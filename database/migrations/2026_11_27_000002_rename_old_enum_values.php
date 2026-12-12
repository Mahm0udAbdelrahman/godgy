<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Renames enum values stored by earlier versions of the app to the values the
 * current enums use, so old rows can still be read (PriceTierEnum,
 * UserTypeEnum, GymStaffRoleEnum, WalletTransactionTypeEnum).
 * Does nothing on a fresh database.
 */
return new class extends Migration
{
    /** [table, column, old value, new value] */
    private const RENAMES = [
        ['price_tiers', 'tier', 'off', 'off_peak'],
        ['users', 'type', 'gym', 'owner'],
        ['gym_staff', 'role', 'reception', 'receptionist'],
        // the only use was the seeded "Demo balance" credit
        ['wallet_transactions', 'type', 'adjustment', 'top_up'],
    ];

    public function up(): void
    {
        foreach (self::RENAMES as [$table, $column, $old, $new]) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, $column)) {
                DB::table($table)->where($column, $old)->update([$column => $new]);
            }
        }
    }

    public function down(): void
    {
        // Not reversed: rows created since then use the new values too.
    }
};
