<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trainee_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('gym_id')->constrained('gyms')->restrictOnDelete();
            $table->foreignId('subscription_plan_id')->constrained('gym_services')->restrictOnDelete(); // monthly / quarterly gym service
            $table->foreignId('negotiation_offer_id')->nullable()->constrained('negotiation_offers')->nullOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('subscriptions')->nullOnDelete(); // bought from a seller
            $table->string('type', 20);
            $table->unsignedSmallInteger('duration_days');
            $table->string('tier', 10);
            $table->time('window_starts_at');
            $table->time('window_ends_at');
            $table->decimal('price', 10, 2);
            $table->string('status', 20)->index();             // SubscriptionStatusEnum
            $table->timestamp('requested_start_at')->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable()->index();
            $table->boolean('freeze_used')->default(false);    // one freeze per subscription
            $table->timestamps();

            $table->index(['trainee_id', 'status']);
            $table->index(['gym_id', 'status']);
        });

        Schema::create('subscription_freezes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscription_id')->constrained('subscriptions')->cascadeOnDelete();
            $table->unsignedTinyInteger('days');               // 3 / 7 / 10
            $table->decimal('fee', 10, 2);
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->timestamp('ended_early_at')->nullable();
            $table->string('status', 20)->index();             // FreezeStatusEnum
            $table->timestamps();
        });

        Schema::create('subscription_sales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscription_id')->constrained('subscriptions')->cascadeOnDelete();
            $table->foreignId('seller_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('buyer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('gym_id')->constrained('gyms')->restrictOnDelete();
            $table->foreignId('negotiation_offer_id')->nullable()->constrained('negotiation_offers')->nullOnDelete();
            $table->unsignedSmallInteger('remaining_days');
            $table->decimal('app_price', 10, 2);               // price set by the app
            $table->decimal('min_accepted_price', 10, 2)->nullable();
            $table->decimal('agreed_price', 10, 2)->nullable();
            $table->decimal('seller_fee_rate', 5, 2)->default(0);
            $table->decimal('buyer_fee_rate', 5, 2)->default(0);
            $table->decimal('seller_fee', 10, 2)->default(0);
            $table->decimal('buyer_fee', 10, 2)->default(0);
            $table->string('visit_code', 10)->nullable()->unique(); // one-time visit card
            $table->timestamp('visit_used_at')->nullable();
            $table->timestamp('gym_confirmed_at')->nullable();      // buyer paid cash in the gym
            $table->timestamp('buyer_confirmed_at')->nullable();
            $table->timestamp('seller_confirmed_at')->nullable();   // seller received his share
            $table->string('status', 20)->index();                  // SubscriptionSaleStatusEnum
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_sales');
        Schema::dropIfExists('subscription_freezes');
        Schema::dropIfExists('subscriptions');
    }
};
