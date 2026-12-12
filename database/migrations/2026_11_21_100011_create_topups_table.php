<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The three credit packages defined by the admin
        Schema::create('topup_packages', function (Blueprint $table) {
            $table->id();
            $table->string('name_ar');
            $table->string('name_en');
            $table->decimal('price', 10, 2);      // what the owner transfers
            $table->decimal('credit', 10, 2);     // what is added to the wallet
            $table->boolean('is_recommended')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('topup_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('topup_package_id')->constrained('topup_packages')->restrictOnDelete();
            $table->decimal('amount', 10, 2);
            $table->decimal('credit', 10, 2);
            $table->string('method', 20);                     // vodafone_cash | instapay
            $table->string('transfer_reference')->nullable();
            $table->string('sender_phone')->nullable();
            $table->string('receipt')->nullable();
            $table->string('status', 20)->index();            // TopupStatusEnum
            $table->string('admin_note')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });

        // Platform revenue ledger (commissions, marketing fees, balances of deleted owners)
        Schema::create('platform_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('type', 30)->index();              // PlatformTransactionTypeEnum
            $table->decimal('amount', 12, 2);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('gym_id')->nullable()->constrained('gyms')->nullOnDelete();
            $table->nullableMorphs('reference');
            $table->string('description')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_transactions');
        Schema::dropIfExists('topup_requests');
        Schema::dropIfExists('topup_packages');
    }
};
