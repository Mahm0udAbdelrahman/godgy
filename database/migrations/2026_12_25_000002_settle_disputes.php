<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An admin settles a booking whose cash the trainee disputed, with the amount that was really paid
 * (0 = nothing was). And a seller who got part of their money says how much.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->unsignedInteger('dispute_settled_amount')->nullable()->after('dispute_reason');
            $table->timestamp('dispute_resolved_at')->nullable()->after('dispute_settled_amount');
            $table->unsignedBigInteger('dispute_resolved_by')->nullable()->after('dispute_resolved_at');
        });
        Schema::table('subscription_sales', function (Blueprint $table) {
            $table->unsignedInteger('payout_received_amount')->nullable()->after('payout_dispute_reason');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn(['dispute_settled_amount', 'dispute_resolved_at', 'dispute_resolved_by']);
        });
        Schema::table('subscription_sales', function (Blueprint $table) {
            $table->dropColumn('payout_received_amount');
        });
    }
};
