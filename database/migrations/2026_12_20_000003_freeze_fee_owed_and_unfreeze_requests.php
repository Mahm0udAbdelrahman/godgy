<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Client change request 2026-12, step 4: a freeze starts at once and its fee is owed until the
 * trainee pays it at the gym to unfreeze (an `unfreeze` request).
 *
 * - `subscription_freezes.fee_status` (owed | paid). Freezes made before this were confirmed by
 *   the gym, which collected the fee then: they are `paid`.
 * - Freezes still waiting for the gym under the old flow (`pending_payment`) start now, as a new
 *   freeze would: active from max(starts_at, now), the plan's end date moved by the days, the one
 *   freeze used, the fee owed. Their `freeze` requests leave the owner's queue.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscription_freezes', function (Blueprint $table) {
            $table->string('fee_status', 10)->default('paid')->after('fee');
        });

        $now = now();
        DB::table('subscription_freezes')->where('status', 'pending_payment')->orderBy('id')
            ->each(function ($freeze) use ($now) {
                $start = max(\Carbon\Carbon::parse($freeze->starts_at), $now);
                DB::table('subscription_freezes')->where('id', $freeze->id)->update([
                    'status'     => 'active',
                    'fee_status' => 'owed',
                    'starts_at'  => $start,
                    'ends_at'    => $start->copy()->addDays((int) $freeze->days),
                    'updated_at' => $now,
                ]);

                $plan = DB::table('subscriptions')->where('id', $freeze->subscription_id)->first();
                if ($plan && $plan->ends_at) {
                    DB::table('subscriptions')->where('id', $plan->id)->update([
                        'freeze_used' => true,
                        'ends_at'     => \Carbon\Carbon::parse($plan->ends_at)->addDays((int) $freeze->days),
                        'updated_at'  => $now,
                    ]);
                }

                DB::table('gym_requests')->where('requestable_type', 'subscription_freeze')
                    ->where('requestable_id', $freeze->id)->where('status', 'pending')
                    ->update(['status' => 'confirmed', 'handled_at' => $now, 'updated_at' => $now]);
            });
    }

    public function down(): void
    {
        Schema::table('subscription_freezes', function (Blueprint $table) {
            $table->dropColumn('fee_status');
        });
    }
};
