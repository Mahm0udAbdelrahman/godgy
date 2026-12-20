<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Client change request 2026-12, step 11: revenue reports freeze and resale fees on their own
 * lines. Before steps 4–6 they were stored as `commission` (the platform type had no freeze or
 * sale case); re-label those rows by what they reference.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('platform_transactions')->where('type', 'commission')
            ->where('reference_type', 'subscription_freeze')->update(['type' => 'freeze']);
        DB::table('platform_transactions')->where('type', 'commission')
            ->where('reference_type', 'subscription_sale')->update(['type' => 'sale']);
    }

    public function down(): void
    {
        DB::table('platform_transactions')->whereIn('type', ['freeze', 'sale'])
            ->whereIn('reference_type', ['subscription_freeze', 'subscription_sale'])->update(['type' => 'commission']);
    }
};
