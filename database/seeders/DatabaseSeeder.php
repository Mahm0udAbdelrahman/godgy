<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            PermissionSeeder::class,
            AdminSeeder::class,
            LocationSeeder::class,
            CatalogSeeder::class,
        ]);

        // The Flutter demo world (test accounts, password "password") is never part of a plain db:seed.
        // Run it on its own: php artisan db:seed --class=GodgyDemoSeeder

        // Demo gym + trainee for local testing only
        if (app()->environment('local')) {
            $this->call(DemoSeeder::class);
        }
    }
}
