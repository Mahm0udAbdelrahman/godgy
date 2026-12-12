<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Brings databases that were migrated with earlier versions of the
 * 2026_11_21_* create migrations up to date. Each column is added only when it
 * is missing, with the same definition as in its create migration, so on a
 * fresh database this migration does nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->add('services', 'kind', fn (Blueprint $t) => $t->string('kind', 20)->default('add_on'));

        $this->add('gyms', 'equipment', fn (Blueprint $t) => $t->json('equipment')->nullable());
        $this->add('gyms', 'opens_at', fn (Blueprint $t) => $t->time('opens_at')->nullable());
        $this->add('gyms', 'closes_at', fn (Blueprint $t) => $t->time('closes_at')->nullable());
        $this->add('gyms', 'daily_capacity', fn (Blueprint $t) => $t->unsignedInteger('daily_capacity')->nullable());
        $this->add('gyms', 'offers_enabled', fn (Blueprint $t) => $t->boolean('offers_enabled')->default(true));
        $this->add('gym_branches', 'is_main', fn (Blueprint $t) => $t->boolean('is_main')->default(false));

        $this->add('gym_staff', 'permissions', fn (Blueprint $t) => $t->json('permissions')->nullable());

        $this->add('gym_services', 'kind', fn (Blueprint $t) => $t->string('kind', 20)->default('add_on')->index());
        $this->add('gym_services', 'name', fn (Blueprint $t) => $t->string('name')->nullable());
        $this->add('gym_services', 'duration_days', fn (Blueprint $t) => $t->unsignedSmallInteger('duration_days')->default(1));

        $this->add('gym_offers', 'reach', fn (Blueprint $t) => $t->string('reach', 20)->default('governorate'));
        $this->add('negotiation_offers', 'date', fn (Blueprint $t) => $t->date('date')->nullable());

        $this->add('bookings', 'subscription_id', fn (Blueprint $t) => $t->unsignedBigInteger('subscription_id')->nullable()->index());
        $this->add('bookings', 'cash_confirmed_at', fn (Blueprint $t) => $t->timestamp('cash_confirmed_at')->nullable());
        $this->add('bookings', 'disputed_at', fn (Blueprint $t) => $t->timestamp('disputed_at')->nullable());
        $this->add('bookings', 'dispute_reason', fn (Blueprint $t) => $t->string('dispute_reason')->nullable());

        $this->add('cash_payments', 'amount_received', fn (Blueprint $t) => $t->decimal('amount_received', 10, 2)->nullable());
        $this->add('ratings', 'booking_id', fn (Blueprint $t) => $t->foreignId('booking_id')->nullable()->constrained('bookings')->nullOnDelete());
        $this->add('ratings', 'tags', fn (Blueprint $t) => $t->json('tags')->nullable());
        $this->add('topup_packages', 'is_recommended', fn (Blueprint $t) => $t->boolean('is_recommended')->default(false));

        $this->add('marketing_ads', 'images', fn (Blueprint $t) => $t->json('images')->nullable());
        $this->add('marketing_ads', 'price', fn (Blueprint $t) => $t->unsignedInteger('price')->default(0));
        $this->add('marketing_ads', 'category', fn (Blueprint $t) => $t->string('category', 20)->default('other'));

        // Old catalog rows got the column default above; give the known ones their real kind,
        // then let every gym service follow the kind of its catalog service.
        DB::table('services')->whereIn('name_en', ['Day pass', 'Gym session'])->update(['kind' => 'day_pass']);
        DB::table('services')->where('name_en', 'Monthly subscription')->update(['kind' => 'monthly']);
        DB::table('services')->where('name_en', 'Quarterly subscription')->update(['kind' => 'quarterly']);
        DB::table('services')->where('name_en', 'Personal trainer')->update(['kind' => 'personal_trainer']);

        DB::table('gym_services')->orderBy('id')->each(function ($row) {
            $kind = DB::table('services')->where('id', $row->service_id)->value('kind');
            if ($kind) {
                DB::table('gym_services')->where('id', $row->id)->update(['kind' => $kind]);
            }
        });
    }

    /**
     * Nothing to undo: these columns belong to the original create migrations.
     */
    public function down(): void {}

    private function add(string $table, string $column, Closure $definition): void
    {
        if (Schema::hasTable($table) && ! Schema::hasColumn($table, $column)) {
            Schema::table($table, fn (Blueprint $t) => $definition($t));
        }
    }
};
