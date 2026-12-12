<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Notifications system (docs/NOTIFICATIONS_SYSTEM.md):
 *  - notifications: the in-app row per recipient gets audience, gym, priority, an idempotency key
 *    and the time FCM accepted its push (the numeric `number` stays the wire id)
 *  - device_tokens: every FCM token of an account, one per phone, tied to the Sanctum session
 *  - admin_notifications: one shared work-queue item per fact for the whole admin team
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notifications', function (Blueprint $table) {
            $table->string('audience', 10)->nullable()->after('notifiable_id');      // trainee | gym
            $table->unsignedBigInteger('gym_id')->nullable()->after('audience');
            $table->string('priority', 10)->default('normal')->after('gym_id');      // high | normal | low
            $table->string('dedupe_key', 191)->nullable()->unique()->after('priority');
            $table->timestamp('pushed_at')->nullable()->after('read_at');

            $table->index(['notifiable_id', 'read_at']);
            $table->index(['notifiable_id', 'created_at']);
            $table->index('gym_id');
        });

        Schema::create('device_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('token', 500);
            $table->char('token_hash', 64)->unique();     // FCM tokens are too long for a unique index
            $table->string('platform', 10)->nullable();   // android | ios
            $table->string('locale', 2)->default('ar');
            // The session that registered it: signing out / revoking the session drops the token
            $table->foreignId('sanctum_token_id')->nullable()->constrained('personal_access_tokens')->cascadeOnDelete();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
        });

        Schema::create('admin_notifications', function (Blueprint $table) {
            $table->id();
            $table->string('type', 64)->index();
            $table->string('priority', 10)->default('normal');
            $table->string('title_ar');
            $table->string('title_en');
            $table->text('body_ar');
            $table->text('body_en');
            $table->json('data')->nullable();
            $table->nullableMorphs('subject');
            $table->string('dedupe_key', 191)->unique();
            $table->string('route')->nullable();          // dashboard route name
            $table->json('route_params')->nullable();
            $table->json('read_by')->nullable();          // admin ids who opened it
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('handled_at')->nullable()->index();
            $table->timestamp('due_at')->nullable();      // SLA deadline
            $table->timestamp('escalated_at')->nullable();
            $table->timestamps();
        });

        // Tokens saved before this table existed keep working
        $now = now();
        DB::table('users')->whereNotNull('fcm_token')->where('fcm_token', '!=', '')->whereNull('deleted_at')
            ->orderBy('id')->select(['id', 'fcm_token', 'locale'])
            ->chunk(500, function ($users) use ($now) {
                DB::table('device_tokens')->insertOrIgnore($users->map(fn ($u) => [
                    'user_id'      => $u->id,
                    'token'        => $u->fcm_token,
                    'token_hash'   => hash('sha256', $u->fcm_token),
                    'locale'       => $u->locale === 'en' ? 'en' : 'ar',
                    'last_seen_at' => $now,
                    'created_at'   => $now,
                    'updated_at'   => $now,
                ])->all());
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_notifications');
        Schema::dropIfExists('device_tokens');

        Schema::table('notifications', function (Blueprint $table) {
            $table->dropIndex(['notifiable_id', 'read_at']);
            $table->dropIndex(['notifiable_id', 'created_at']);
            $table->dropIndex(['gym_id']);
            $table->dropUnique(['dedupe_key']);
            $table->dropColumn(['audience', 'gym_id', 'priority', 'dedupe_key', 'pushed_at']);
        });
    }
};
