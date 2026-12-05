<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gyms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $table->string('name_ar');
            $table->string('name_en');
            $table->text('description_ar')->nullable();
            $table->text('description_en')->nullable();
            $table->string('logo')->nullable();
            $table->string('cover')->nullable();
            $table->string('phone')->nullable();
            $table->foreignId('country_id')->constrained('countries')->restrictOnDelete();
            $table->foreignId('city_id')->constrained('cities')->restrictOnDelete();
            $table->foreignId('region_id')->nullable()->constrained('regions')->nullOnDelete();
            $table->string('address')->nullable();
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->json('equipment')->nullable();                     // EquipmentEnum values
            $table->time('opens_at')->nullable();
            $table->time('closes_at')->nullable();
            $table->unsignedInteger('daily_capacity')->nullable();
            $table->string('status', 20)->default('draft')->index();   // GymStatusEnum
            $table->string('rejection_reason')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            // owner switches
            $table->boolean('is_open')->default(true);
            $table->boolean('freeze_enabled')->default(false);
            $table->boolean('negotiation_enabled')->default(false);
            $table->boolean('sale_enabled')->default(false);
            $table->boolean('offers_enabled')->default(true);
            $table->decimal('rating_avg', 3, 2)->default(0);
            $table->unsignedInteger('rating_count')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'city_id', 'region_id']);
        });

        Schema::create('gym_branches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gym_id')->constrained('gyms')->cascadeOnDelete();
            $table->string('name');
            $table->boolean('is_main')->default(false);
            $table->string('phone')->nullable();
            $table->foreignId('city_id')->nullable()->constrained('cities')->nullOnDelete();
            $table->foreignId('region_id')->nullable()->constrained('regions')->nullOnDelete();
            $table->string('address')->nullable();
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('gym_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gym_id')->constrained('gyms')->cascadeOnDelete();
            $table->string('path');
            $table->timestamps();
        });

        Schema::create('gym_equipment', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gym_id')->constrained('gyms')->cascadeOnDelete();
            $table->foreignId('equipment_template_id')->nullable()->constrained('equipment_templates')->nullOnDelete();
            $table->string('name');
            $table->unsignedInteger('quantity')->default(1);
            $table->string('image')->nullable();
            $table->timestamps();
        });

        // Owner closes / opens the gym. While closed, running subscriptions are frozen for free.
        Schema::create('gym_closures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gym_id')->constrained('gyms')->cascadeOnDelete();
            $table->timestamp('closed_at');
            $table->timestamp('opened_at')->nullable();
            $table->unsignedInteger('days')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gym_closures');
        Schema::dropIfExists('gym_equipment');
        Schema::dropIfExists('gym_images');
        Schema::dropIfExists('gym_branches');
        Schema::dropIfExists('gyms');
    }
};
