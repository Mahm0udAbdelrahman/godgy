<?php

use App\Enums\BookingStatusEnum;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * LARAVEL_API_CONTRACT.md changelog 2026-12-05: the owner Orders tab (blocked trainees,
 * membership requests, a `booking` request per waiting booking) and the new marketing ad fields.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gym_blocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gym_id')->constrained('gyms')->cascadeOnDelete();
            $table->foreignId('trainee_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('blocked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['gym_id', 'trainee_id']);
        });

        Schema::create('gym_memberships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gym_id')->constrained('gyms')->cascadeOnDelete();
            $table->foreignId('trainee_id')->constrained('users')->cascadeOnDelete();
            $table->string('status', 20)->default('pending');   // pending | active | rejected
            $table->timestamp('handled_at')->nullable();
            $table->timestamps();

            $table->index(['gym_id', 'status']);
        });

        Schema::table('marketing_ads', function (Blueprint $table) {
            $table->string('seller_name', 80)->nullable()->after('user_id');
            $table->decimal('day_price', 10, 2)->nullable()->after('fee');
        });

        // Bookings still waiting at the desk become `booking` rows of the Orders tab
        $today = now(config('app.business_timezone', 'Africa/Cairo'))->toDateString();
        DB::table('bookings')
            ->where('status', BookingStatusEnum::BOOKED->value)
            ->whereDate('booking_date', '>=', $today)
            ->whereNotExists(fn ($q) => $q->from('gym_requests')
                ->whereColumn('gym_requests.requestable_id', 'bookings.id')
                ->where('gym_requests.requestable_type', 'booking')
                ->where('gym_requests.status', 'pending'))
            ->orderBy('id')
            ->each(function ($booking) {
                DB::table('gym_requests')->insert([
                    'gym_id'           => $booking->gym_id,
                    'branch_id'        => $booking->branch_id,
                    'trainee_id'       => $booking->trainee_id,
                    'type'             => 'booking',
                    'requestable_type' => 'booking',
                    'requestable_id'   => $booking->id,
                    'amount'           => $booking->price,
                    'details'          => null,
                    'status'           => 'pending',
                    'created_at'       => $booking->created_at,
                    'updated_at'       => now(),
                ]);
            });
    }

    public function down(): void
    {
        Schema::table('marketing_ads', function (Blueprint $table) {
            $table->dropColumn(['seller_name', 'day_price']);
        });
        Schema::dropIfExists('gym_memberships');
        Schema::dropIfExists('gym_blocks');
    }
};
