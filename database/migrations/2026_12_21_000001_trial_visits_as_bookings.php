<?php

use App\Enums\BookingStatusEnum;
use App\Enums\GymRequestStatusEnum;
use App\Enums\GymRequestTypeEnum;
use App\Enums\SubscriptionSaleStatusEnum;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Client change 2026-12-21: a market trial visit («كارت زيارة») is a free booking — in the
 * trainee's bookings, in the gym's new bookings, and started at reception with its code like
 * any booking. Its code is the booking's code.
 *
 * Trial passes already handed out and not used get their booking now, with their `TR-…` code.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->unsignedBigInteger('resale_trial_id')->nullable()->index()->after('subscription_sale_id');
        });
        Schema::table('resale_trials', function (Blueprint $table) {
            $table->unsignedBigInteger('booking_id')->nullable()->index()->after('buyer_id');
        });

        $open = [SubscriptionSaleStatusEnum::LISTED->value, SubscriptionSaleStatusEnum::RESERVED->value];
        $trials = DB::table('resale_trials')
            ->join('subscription_sales', 'subscription_sales.id', '=', 'resale_trials.subscription_sale_id')
            ->join('subscriptions', 'subscriptions.id', '=', 'subscription_sales.subscription_id')
            ->whereNull('resale_trials.used_at')->whereNull('resale_trials.booking_id')
            ->whereIn('subscription_sales.status', $open)
            ->select('resale_trials.*', 'subscription_sales.gym_id', 'subscriptions.subscription_plan_id',
                'subscriptions.tier', 'subscriptions.window_starts_at', 'subscriptions.window_ends_at')
            ->get();

        foreach ($trials as $t) {
            $now = now();
            $bookingId = DB::table('bookings')->insertGetId([
                'code'             => $t->code,
                'trainee_id'       => $t->buyer_id,
                'gym_id'           => $t->gym_id,
                'gym_service_id'   => $t->subscription_plan_id,
                'booking_date'     => substr((string) $t->created_at, 0, 10),
                'tier'             => $t->tier,
                'window_starts_at' => $t->window_starts_at,
                'window_ends_at'   => $t->window_ends_at,
                'price'            => 0,
                'status'           => BookingStatusEnum::BOOKED->value,
                'resale_trial_id'  => $t->id,
                'created_at'       => $t->created_at ?? $now,
                'updated_at'       => $now,
            ]);
            DB::table('resale_trials')->where('id', $t->id)->update(['booking_id' => $bookingId]);
            DB::table('gym_requests')->insert([
                'type'             => GymRequestTypeEnum::BOOKING->value,
                'status'           => GymRequestStatusEnum::PENDING->value,
                'requestable_type' => 'booking',
                'requestable_id'   => $bookingId,
                'gym_id'           => $t->gym_id,
                'trainee_id'       => $t->buyer_id,
                'amount'           => 0,
                'details'          => 'Trial visit',
                'created_at'       => $t->created_at ?? $now,
                'updated_at'       => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('resale_trials', function (Blueprint $table) {
            $table->dropIndex(['booking_id']);
            $table->dropColumn('booking_id');
        });
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropIndex(['resale_trial_id']);
            $table->dropColumn('resale_trial_id');
        });
    }
};
