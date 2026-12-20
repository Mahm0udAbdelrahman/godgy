<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * - services.category: the catalog's two sections (subscription / visit), from each row's kind.
 * - gym_services.legacy_name: gyms can no longer name their services; a name an owner typed is
 *   kept here for the admin and the service shows its catalog name from now on.
 * The `any_time` window needs no schema change: tiers are string(10) columns.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('services', 'category')) {
            Schema::table('services', function (Blueprint $table) {
                $table->string('category', 20)->default('visit')->after('kind')->index();
            });
        }
        DB::table('services')->whereIn('kind', ['monthly', 'quarterly'])->update(['category' => 'subscription']);
        DB::table('services')->whereNotIn('kind', ['monthly', 'quarterly'])->update(['category' => 'visit']);

        if (! Schema::hasColumn('gym_services', 'legacy_name')) {
            Schema::table('gym_services', function (Blueprint $table) {
                $table->string('legacy_name')->nullable()->after('name');
            });
        }

        $catalogNames = DB::table('services')->get(['id', 'name_ar', 'name_en'])->keyBy('id');
        DB::table('gym_services')->whereNotNull('name')->orderBy('id')->each(function ($row) use ($catalogNames) {
            $catalog = $catalogNames->get($row->service_id);
            $isCatalogName = $catalog && in_array($row->name, [$catalog->name_ar, $catalog->name_en], true);
            DB::table('gym_services')->where('id', $row->id)->update([
                'legacy_name' => $isCatalogName ? null : $row->name,
                'name'        => null,
            ]);
        });
    }

    public function down(): void
    {
        DB::table('gym_services')->whereNotNull('legacy_name')->update(['name' => DB::raw('legacy_name')]);
        Schema::table('gym_services', fn (Blueprint $table) => $table->dropColumn('legacy_name'));
        Schema::table('services', fn (Blueprint $table) => $table->dropColumn('category'));
    }
};
