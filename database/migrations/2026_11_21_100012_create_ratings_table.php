<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Mutual rating after a visit: trainee rates the gym, gym rates the trainee.
     * Ratings of trainees are visible only to gym owners and the admin.
     */
    public function up(): void
    {
        Schema::create('ratings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('check_in_id')->constrained('check_ins')->cascadeOnDelete();
            $table->foreignId('booking_id')->nullable()->constrained('bookings')->nullOnDelete();
            $table->foreignId('gym_id')->constrained('gyms')->cascadeOnDelete();
            $table->foreignId('trainee_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('rater_id')->constrained('users')->cascadeOnDelete();
            $table->string('target', 10);                 // gym | trainee
            $table->unsignedTinyInteger('stars');
            $table->json('tags')->nullable();             // ReviewTagEnum values
            $table->text('comment')->nullable();
            $table->timestamps();

            $table->unique(['check_in_id', 'target']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ratings');
    }
};
