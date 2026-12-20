<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Catalog rows seeded while model events were silenced never got a `key`, so templates
 * and pricing could not match them. Give those rows the same key the catalog gives new ones.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('services')->where(fn ($q) => $q->whereNull('key')->orWhere('key', ''))->orderBy('id')
            ->each(function ($row) {
                $base = Str::slug((string) $row->name_en, '_') ?: 'service';
                $key  = $base;
                for ($i = 2; DB::table('services')->where('key', $key)->exists(); $i++) {
                    $key = "{$base}_{$i}";
                }
                DB::table('services')->where('id', $row->id)->update(['key' => $key]);
            });
    }

    public function down(): void
    {
        // keys belong to the catalog rows; rolling back keeps them
    }
};
