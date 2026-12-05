<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gym_staff', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gym_id')->constrained('gyms')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('gym_branches')->nullOnDelete();
            $table->string('role', 20);                 // GymStaffRoleEnum
            $table->json('permissions')->nullable();    // StaffPermissionEnum values
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['gym_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gym_staff');
    }
};
