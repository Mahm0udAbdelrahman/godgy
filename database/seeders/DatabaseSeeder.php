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
            GodgyDemoSeeder::class

        ]);

        // Demo gym + trainee for local testing only
        if (app()->environment('local')) {
            $this->call(DemoSeeder::class);
        }
    }
}
