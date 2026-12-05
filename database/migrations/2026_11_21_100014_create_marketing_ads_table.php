<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Marketing ads sold to trainees and gym owners; published after admin confirmation
        Schema::create('marketing_ads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('image')->nullable();
            $table->json('images')->nullable();
            $table->unsignedInteger('price')->default(0);         // price of the advertised product
            $table->string('category', 20)->default('other');   // MarketingCategoryEnum
            $table->string('contact_phone')->nullable();
            $table->unsignedSmallInteger('duration_days')->default(7);
            $table->decimal('fee', 10, 2)->default(0);
            $table->string('payment_method', 20);             // free | wallet | vodafone_cash | instapay
            $table->string('transfer_reference')->nullable();
            $table->string('receipt')->nullable();
            $table->string('status', 20)->index();            // MarketingAdStatusEnum
            $table->string('admin_note')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->unsignedInteger('views')->default(0);
            $table->timestamps();
        });

        // Favorites and reports on gyms, gym offers and marketing ads
        Schema::create('favorites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->morphs('favoritable');
            $table->timestamps();
            $table->unique(['user_id', 'favoritable_type', 'favoritable_id']);
        });

        Schema::create('reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->morphs('reportable');
            $table->string('reason');
            $table->text('details')->nullable();
            $table->string('status', 20)->default('open')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reports');
        Schema::dropIfExists('favorites');
        Schema::dropIfExists('marketing_ads');
    }
};
