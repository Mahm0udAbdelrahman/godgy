<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Owner / staff queue of things waiting for the gym: cash of a checked-in booking,
     * subscription payment, freeze fee and subscription resale payment.
     */
    public function up(): void
    {
        Schema::create('gym_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gym_id')->constrained('gyms')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('gym_branches')->nullOnDelete();
            $table->foreignId('trainee_id')->constrained('users')->cascadeOnDelete();
            $table->string('type', 20);                       // GymRequestTypeEnum
            $table->morphs('requestable');                    // booking | subscription | subscription_freeze | subscription_sale
            $table->decimal('amount', 10, 2)->nullable();
            $table->string('details')->nullable();
            $table->string('status', 20)->default('pending'); // GymRequestStatusEnum
            $table->string('reject_reason')->nullable();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('handled_at')->nullable();
            $table->timestamps();

            $table->index(['gym_id', 'status', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gym_requests');
    }
};
