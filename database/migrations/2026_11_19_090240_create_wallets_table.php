<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Prepaid credit package of a gym owner. Platform commission is deducted
     * from here. Every movement is recorded in wallet_transactions (ledger).
     */
    public function up(): void
    {
        Schema::create('wallets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->restrictOnDelete();
            $table->decimal('balance', 12, 2)->default(0);
            $table->timestamp('low_balance_notified_at')->nullable();
            $table->timestamps();
        });

        Schema::create('wallet_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wallet_id')->constrained('wallets')->restrictOnDelete();
            $table->string('type', 30)->index();         // WalletTransactionTypeEnum
            $table->decimal('amount', 12, 2);            // signed: + credit / - debit
            $table->decimal('balance_after', 12, 2);
            $table->nullableMorphs('reference');         // what caused it (payment, topup, ...)
            $table->string('description')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_transactions');
        Schema::dropIfExists('wallets');
    }
};
