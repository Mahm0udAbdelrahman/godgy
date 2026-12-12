<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Aligns the schema and the stored enum values with LARAVEL_API_CONTRACT.md (2026-12-04):
 * new owner-side columns, the resale trial passes, numeric notification ids and the
 * renamed wire values (staff permissions, roles, statuses, categories, methods).
 */
return new class extends Migration
{
    /** [table, column, old value, new value] */
    private const RENAMES = [
        ['gym_staff', 'role', 'receptionist', 'reception'],
        ['gyms', 'status', 'under_review', 'pending_review'],
        ['marketing_ads', 'status', 'approved', 'live'],
        ['marketing_ads', 'category', 'coaching', 'pt_packages'],
        ['marketing_ads', 'category', 'apparel', 'other'],
        ['marketing_ads', 'payment_method', 'wallet', 'package'],
        ['marketing_ads', 'payment_method', 'vodafone_cash', 'manual_transfer'],
        ['marketing_ads', 'payment_method', 'instapay', 'manual_transfer'],
        ['topup_requests', 'method', 'instapay', 'insta_pay'],
    ];

    /** Old staff permission => new permission (null = dropped: staff management is owner-only now). */
    private const PERMISSIONS = [
        'confirm_entry_cash' => 'confirm_entry_cash',
        'manage_prices'      => 'edit_prices_times',
        'manage_switches'    => 'switches_ads',
        'manage_offers'      => 'switches_ads',
        'manage_marketing'   => 'switches_ads',
        'view_wallet'        => 'top_up_package',
        'manage_staff'       => null,
    ];

    public function up(): void
    {
        $this->notificationNumbers();

        Schema::table('gyms', function (Blueprint $table) {
            $table->json('role_permissions')->nullable();      // {"reception": [...], "manager": [...]}
            $table->timestamp('submitted_at')->nullable();
        });

        Schema::table('gym_offers', function (Blueprint $table) {
            $table->timestamp('valid_until')->nullable();
            $table->string('booking_method', 30)->default('app_today_or_tomorrow');
            $table->unsignedSmallInteger('duration_days')->default(1);
            $table->unsignedInteger('max_attendance')->nullable();
            $table->boolean('show_negotiation')->default(false);
            $table->decimal('publishing_fee', 10, 2)->default(0);
        });

        Schema::table('services', function (Blueprint $table) {
            $table->string('key', 60)->nullable()->unique();   // ServiceTemplate.key
        });
        DB::table('services')->orderBy('id')->get(['id', 'name_en'])->each(function ($row) {
            $key = Str::slug($row->name_en, '_') ?: 'service';
            if (DB::table('services')->where('key', $key)->exists()) {
                $key .= '_' . $row->id;
            }
            DB::table('services')->where('id', $row->id)->update(['key' => $key]);
        });

        Schema::table('cash_payments', function (Blueprint $table) {
            $table->string('reference', 20)->nullable()->unique();  // "TX-58213"
            $table->json('add_on_ids')->nullable();
            $table->string('summary')->nullable();
        });

        Schema::table('subscription_sales', function (Blueprint $table) {
            $table->timestamp('seller_paid_at')->nullable();
            $table->timestamp('transferred_at')->nullable();
        });

        Schema::table('topup_packages', function (Blueprint $table) {
            $table->string('description_ar')->nullable();
            $table->string('description_en')->nullable();
        });

        // One trial visit per listing per buyer
        Schema::create('resale_trials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscription_sale_id')->constrained('subscription_sales')->cascadeOnDelete();
            $table->foreignId('buyer_id')->constrained('users')->cascadeOnDelete();
            $table->string('code', 12)->unique();
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
            $table->unique(['subscription_sale_id', 'buyer_id']);
        });

        foreach (self::RENAMES as [$table, $column, $old, $new]) {
            DB::table($table)->where($column, $old)->update([$column => $new]);
        }

        DB::table('gym_staff')->whereNotNull('permissions')->orderBy('id')->get(['id', 'permissions'])->each(function ($row) {
            $old = json_decode($row->permissions, true) ?: [];
            $new = array_values(array_unique(array_filter(array_map(fn ($p) => self::PERMISSIONS[$p] ?? null, $old))));
            DB::table('gym_staff')->where('id', $row->id)->update(['permissions' => json_encode($new)]);
        });
    }

    /**
     * The app reads notification ids as integers; Laravel's database channel stores UUIDs,
     * so every row also gets an auto-increment number that the API exposes as `id`.
     */
    private function notificationNumbers(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE notifications ADD number BIGINT UNSIGNED NOT NULL AUTO_INCREMENT UNIQUE');

            return;
        }

        Schema::table('notifications', function (Blueprint $table) {
            $table->unsignedBigInteger('number')->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('resale_trials');
        Schema::table('notifications', fn (Blueprint $t) => $t->dropColumn('number'));
        Schema::table('gyms', fn (Blueprint $t) => $t->dropColumn(['role_permissions', 'submitted_at']));
        Schema::table('gym_offers', fn (Blueprint $t) => $t->dropColumn(['valid_until', 'booking_method', 'duration_days', 'max_attendance', 'show_negotiation', 'publishing_fee']));
        Schema::table('services', function (Blueprint $t) {
            $t->dropUnique(['key']);
            $t->dropColumn('key');
        });
        Schema::table('cash_payments', function (Blueprint $t) {
            $t->dropUnique(['reference']);
            $t->dropColumn(['reference', 'add_on_ids', 'summary']);
        });
        Schema::table('subscription_sales', fn (Blueprint $t) => $t->dropColumn(['seller_paid_at', 'transferred_at']));
        Schema::table('topup_packages', fn (Blueprint $t) => $t->dropColumn(['description_ar', 'description_en']));
        // Enum renames are not reversed: the code only understands the new values.
    }
};
