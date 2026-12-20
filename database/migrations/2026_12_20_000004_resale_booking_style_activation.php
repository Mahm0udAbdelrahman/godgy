<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Client change request 2026-12, step 5–6: a reserved resale is activated at the gym like a
 * booking. The reservation opens a booking for the buyer (code / QR); reception checks it and
 * confirms the cash; the buyer approves; the plan moves. GODGY's commission is its own rate
 * (`sale_platform_rate`), taken from the gym's package — snapshotted on the sale with the other two.
 *
 * Sales reserved before this have no booking and finish on the old four handover steps.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscription_sales', function (Blueprint $table) {
            $table->decimal('platform_fee_rate', 5, 2)->default(0)->after('buyer_fee_rate');
            $table->decimal('platform_fee', 10, 2)->default(0)->after('buyer_fee');
            $table->unsignedBigInteger('booking_id')->nullable()->index()->after('negotiation_offer_id');
        });
        Schema::table('bookings', function (Blueprint $table) {
            $table->unsignedBigInteger('subscription_sale_id')->nullable()->index()->after('subscription_id');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropIndex(['subscription_sale_id']);
            $table->dropColumn('subscription_sale_id');
        });
        Schema::table('subscription_sales', function (Blueprint $table) {
            $table->dropIndex(['booking_id']);
            $table->dropColumn(['platform_fee_rate', 'platform_fee', 'booking_id']);
        });
    }
};
