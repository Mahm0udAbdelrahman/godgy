<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * Model events stay on: Service::creating gives every catalog row its `key`,
     * which the owner app's templates and pricing refer to.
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
