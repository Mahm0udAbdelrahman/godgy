<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->nullable()->unique();   // staff may have phone only
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password')->nullable();          // null for Google-only accounts
            $table->string('google_id')->nullable()->unique();
            $table->string('phone')->nullable()->unique();
            $table->timestamp('phone_verified_at')->nullable();
            $table->string('image')->nullable();
            $table->boolean('is_active')->default(true);
            $table->text('fcm_token')->nullable();
            $table->string('type')->nullable()->index();      // null = dashboard user, see UserTypeEnum
            $table->string('locale', 5)->default('ar');
            $table->foreignId('country_id')->nullable()->constrained('countries')->nullOnDelete();
            $table->foreignId('city_id')->nullable()->constrained('cities')->nullOnDelete();
            $table->foreignId('region_id')->nullable()->constrained('regions')->nullOnDelete();
            // trainee profile
            $table->unsignedSmallInteger('height')->nullable();   // cm
            $table->decimal('weight', 5, 2)->nullable();         // kg
            $table->string('appearance', 20)->nullable();         // app theme: light / dark / system
            $table->string('qr_token', 64)->nullable()->unique(); // personal QR scanned at reception
            $table->rememberToken();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('sessions');
    }
};
