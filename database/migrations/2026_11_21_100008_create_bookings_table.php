<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->string('code', 10)->unique();                  // entry code (also encoded in QR)
            $table->foreignId('trainee_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('gym_id')->constrained('gyms')->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('gym_branches')->nullOnDelete();
            $table->foreignId('gym_service_id')->nullable()->constrained('gym_services')->nullOnDelete();
            $table->foreignId('gym_offer_id')->nullable()->constrained('gym_offers')->nullOnDelete();
            $table->foreignId('negotiation_offer_id')->nullable()->constrained('negotiation_offers')->nullOnDelete();
            $table->date('booking_date');
            $table->string('tier', 10)->nullable();
            $table->time('window_starts_at')->nullable();
            $table->time('window_ends_at')->nullable();
            $table->decimal('price', 10, 2);
            $table->string('status', 30)->index();                 // BookingStatusEnum
            $table->unsignedBigInteger('subscription_id')->nullable()->index(); // booking that buys a subscription
            $table->timestamp('checked_in_at')->nullable();
            $table->timestamp('cash_confirmed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('disputed_at')->nullable();
            $table->string('dispute_reason')->nullable();
            $table->timestamps();

            $table->index(['gym_id', 'booking_date']);
            $table->index(['trainee_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bookings');
    }
};
