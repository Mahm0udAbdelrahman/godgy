<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Price offers from a trainee. Auto accepted when >= min accepted price,
     * otherwise auto rejected. Max 3 attempts per trainee per item.
     */
    public function up(): void
    {
        Schema::create('negotiation_offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trainee_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('gym_id')->constrained('gyms')->cascadeOnDelete();
            $table->morphs('negotiable');                 // gym_service | subscription_plan | subscription_sale
            $table->string('tier', 10)->nullable();       // tier the offer is made on
            $table->date('date')->nullable();             // booking day the offer is made for
            $table->decimal('amount', 10, 2);
            $table->string('status', 20);                 // NegotiationStatusEnum
            $table->timestamp('used_at')->nullable();     // consumed by a booking / subscription / purchase
            $table->timestamps();

            $table->index(['trainee_id', 'negotiable_type', 'negotiable_id'], 'negotiation_attempts_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('negotiation_offers');
    }
};
