<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Offer ads created by the gym owner: a bundle of gym services sold
     * together at a lower price; trainees still see every service with its own price.
     */
    public function up(): void
    {
        Schema::create('gym_offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gym_id')->constrained('gyms')->cascadeOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('image')->nullable();
            $table->decimal('price', 10, 2);
            $table->string('reach', 20)->default('governorate');   // area | governorate
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('views')->default(0);
            $table->timestamps();
        });

        Schema::create('gym_offer_service', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gym_offer_id')->constrained('gym_offers')->cascadeOnDelete();
            $table->foreignId('gym_service_id')->constrained('gym_services')->cascadeOnDelete();
            $table->unique(['gym_offer_id', 'gym_service_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gym_offer_service');
        Schema::dropIfExists('gym_offers');
    }
};
