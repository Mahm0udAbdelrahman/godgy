<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The trainee's daily "check in today" on an active plan (client change request 2026-12, step 3).
 * Once per plan per calendar day in the gyms' time zone: the unique key holds that under double taps.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_check_ins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscription_id')->constrained()->cascadeOnDelete();
            $table->foreignId('trainee_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('gym_id')->constrained()->cascadeOnDelete();
            $table->date('check_in_date');
            $table->timestamp('created_at')->nullable();

            $table->unique(['subscription_id', 'check_in_date']);
            $table->index(['gym_id', 'check_in_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_check_ins');
    }
};
