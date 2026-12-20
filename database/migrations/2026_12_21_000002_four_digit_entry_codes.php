<?php

use App\Services\CodeGenerator;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Client change 2026-12-21: entry codes are always 4 digits ("4827"), easy to read out at the
 * desk. Unique among a gym's open bookings only (reception looks a code up within its gym), so
 * the global unique indexes go. Open bookings (booked / checked in) get a 4-digit code now, and
 * their trial passes follow; closed ones keep theirs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropUnique(['code']);
            $table->index(['gym_id', 'code']);
        });
        Schema::table('resale_trials', function (Blueprint $table) {
            $table->dropUnique(['code']);
            $table->index('code');
        });

        DB::table('bookings')->whereIn('status', ['booked', 'checked_in'])->orderBy('id')->get(['id', 'gym_id', 'code'])
            ->each(function ($b) {
                if (preg_match('/^\d{4}$/', (string) $b->code)) {
                    return;
                }
                $code = CodeGenerator::entryCode((int) $b->gym_id);
                DB::table('bookings')->where('id', $b->id)->update(['code' => $code]);
                DB::table('resale_trials')->where('booking_id', $b->id)->update(['code' => $code]);
            });
    }

    public function down(): void
    {
        Schema::table('resale_trials', function (Blueprint $table) {
            $table->dropIndex(['code']);
            $table->unique('code');
        });
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropIndex(['gym_id', 'code']);
            $table->unique('code');
        });
    }
};
