<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Every sellable item of a gym: day pass, add-ons, personal trainer and the
     * monthly / quarterly subscriptions (kind = monthly | quarterly).
     */
    public function up(): void
    {
        Schema::create('gym_services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gym_id')->constrained('gyms')->cascadeOnDelete();
            $table->foreignId('service_id')->constrained('services')->restrictOnDelete(); // admin catalog -> commission
            $table->string('kind', 20)->index();                       // ServiceKindEnum
            $table->string('name')->nullable();                        // custom name, falls back to the catalog name
            $table->unsignedSmallInteger('duration_days')->default(1);
            $table->text('description')->nullable();
            $table->unsignedInteger('max_attendance')->nullable();    // daily capacity per price window
            $table->decimal('discount_percent', 5, 2)->default(0);
            $table->boolean('is_active')->default(true);               // owner switch
            $table->boolean('negotiation_enabled')->default(false);    // closed by default
            $table->decimal('min_accepted_price', 10, 2)->nullable();
            $table->timestamps();
        });

        // Three prices (peak / mid / off_peak), each with its own time window
        Schema::create('price_tiers', function (Blueprint $table) {
            $table->id();
            $table->morphs('priceable');                               // gym_service
            $table->string('tier', 10);                                // PriceTierEnum
            $table->time('starts_at');
            $table->time('ends_at');
            $table->decimal('price', 10, 2);
            $table->timestamps();

            $table->unique(['priceable_type', 'priceable_id', 'tier']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('price_tiers');
        Schema::dropIfExists('gym_services');
    }
};
