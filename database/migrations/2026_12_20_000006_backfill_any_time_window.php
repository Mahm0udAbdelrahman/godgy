<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Existing subscription services (monthly / quarterly) get the fourth «أي وقت» window.
 * Before the any-time feature they only had the three timed windows, so the app offered
 * plans without it. Visits stay on the three timed windows.
 *
 * The backfilled window runs over the gym's opening hours (06:00–23:59 when not set) and
 * costs 20% above the dearest timed window — the same suggestion the app makes. Prices can
 * be edited later by the gym owner like any other window.
 */
return new class extends Migration
{
    public function up(): void
    {
        $plans = DB::table('gym_services')
            ->join('gyms', 'gyms.id', '=', 'gym_services.gym_id')
            ->whereIn('gym_services.kind', ['monthly', 'quarterly'])
            ->select('gym_services.id', 'gyms.opens_at', 'gyms.closes_at')
            ->get();

        foreach ($plans as $plan) {
            $hasAnyTime = DB::table('price_tiers')
                ->where('priceable_type', 'gym_service')
                ->where('priceable_id', $plan->id)
                ->where('tier', 'any_time')
                ->exists();
            if ($hasAnyTime) {
                continue;
            }

            $highest = DB::table('price_tiers')
                ->where('priceable_type', 'gym_service')
                ->where('priceable_id', $plan->id)
                ->where('tier', '!=', 'any_time')
                ->max('price');
            if ($highest === null) {
                continue;
            }

            $from = $plan->opens_at ? substr((string) $plan->opens_at, 0, 5) : '06:00';
            $to   = $plan->closes_at ? substr((string) $plan->closes_at, 0, 5) : '23:59';
            if ($from === $to) {
                $from = '06:00';
                $to   = '23:59';
            }

            $price = (int) ceil((float) $highest * 1.2);
            if ($price <= (float) $highest) {
                $price = (int) $highest + 1;
            }

            DB::table('price_tiers')->insert([
                'priceable_type' => 'gym_service',
                'priceable_id'   => $plan->id,
                'tier'           => 'any_time',
                'starts_at'      => $from,
                'ends_at'        => $to,
                'price'          => $price,
                'created_at'     => now(),
                'updated_at'     => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('price_tiers')
            ->where('priceable_type', 'gym_service')
            ->where('tier', 'any_time')
            ->whereIn('priceable_id', function ($query) {
                $query->select('id')->from('gym_services')->whereIn('kind', ['monthly', 'quarterly']);
            })
            ->delete();
    }
};
