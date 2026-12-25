<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The seller of a resold plan confirms themself that they got their money: `seller_paid_at` is what
 * the gym says, `seller_confirmed_at` what the seller says. A seller who says "I didn't get it" opens
 * a payout dispute the admin settles.
 *
 * Sales the gym closed before this stay closed: past sellers are not asked.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscription_sales', function (Blueprint $table) {
            $table->timestamp('payout_disputed_at')->nullable()->after('seller_paid_at');
            $table->string('payout_dispute_reason')->nullable()->after('payout_disputed_at');
            $table->timestamp('payout_resolved_at')->nullable()->after('payout_dispute_reason');
            $table->unsignedBigInteger('payout_resolved_by')->nullable()->after('payout_resolved_at');
        });

        DB::table('subscription_sales')->whereNotNull('booking_id')
            ->whereNotNull('seller_paid_at')->whereNull('seller_confirmed_at')
            ->update(['seller_confirmed_at' => DB::raw('seller_paid_at')]);
    }

    public function down(): void
    {
        Schema::table('subscription_sales', function (Blueprint $table) {
            $table->dropColumn(['payout_disputed_at', 'payout_dispute_reason', 'payout_resolved_at', 'payout_resolved_by']);
        });
    }
};
