<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cash paid inside the gym. Reception confirms receipt, then the trainee
     * approves the amount; only then the operation is completed and the
     * platform commission is deducted from the gym owner's wallet.
     */
    public function up(): void
    {
        Schema::create('cash_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gym_id')->constrained('gyms')->restrictOnDelete();
            $table->foreignId('trainee_id')->constrained('users')->restrictOnDelete();
            $table->morphs('payable');                         // booking | subscription | subscription_freeze
            $table->decimal('amount', 10, 2);
            $table->decimal('amount_received', 10, 2)->nullable();  // what reception actually received
            $table->decimal('commission_rate', 5, 2)->default(0);
            $table->decimal('commission_amount', 10, 2)->default(0);
            $table->string('status', 20)->index();             // CashPaymentStatusEnum
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('trainee_responded_at')->nullable();
            $table->timestamps();
        });

        Schema::create('check_ins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gym_id')->constrained('gyms')->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('gym_branches')->nullOnDelete();
            $table->foreignId('trainee_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('booking_id')->nullable()->constrained('bookings')->nullOnDelete();
            $table->foreignId('subscription_id')->nullable()->constrained('subscriptions')->nullOnDelete();
            $table->foreignId('subscription_sale_id')->nullable()->constrained('subscription_sales')->nullOnDelete();
            $table->foreignId('checked_in_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('method', 10);                      // qr | code
            $table->timestamps();

            $table->index(['gym_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('check_ins');
        Schema::dropIfExists('cash_payments');
    }
};
