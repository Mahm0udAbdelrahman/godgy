<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Today's offers paid by manual transfer (Vodafone Cash / InstaPay): they wait for the admin
 * like transfer-paid ads. Offers created by one request share one fee and one `batch`, and are
 * reviewed together. Existing offers were paid from the package and stay `published`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gym_offers', function (Blueprint $table) {
            $table->string('status', 20)->default('published')->after('is_active');   // pending | published | rejected
            $table->string('payment_method', 20)->default('package')->after('publishing_fee'); // package | free | vodafone_cash | insta_pay | manual_transfer
            $table->string('transfer_reference', 100)->nullable()->after('payment_method');
            $table->string('receipt')->nullable()->after('transfer_reference');
            $table->string('admin_note')->nullable()->after('receipt');
            $table->uuid('batch')->nullable()->index()->after('admin_note');
            $table->timestamp('reviewed_at')->nullable()->after('batch');
        });
    }

    public function down(): void
    {
        Schema::table('gym_offers', function (Blueprint $table) {
            $table->dropIndex(['batch']);
            $table->dropColumn(['status', 'payment_method', 'transfer_reference', 'receipt', 'admin_note', 'batch', 'reviewed_at']);
        });
    }
};
