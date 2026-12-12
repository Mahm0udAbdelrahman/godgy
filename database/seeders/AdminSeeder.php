<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class AdminSeeder extends Seeder
{
    /**
     * Super admin with every permission. Credentials come from ADMIN_EMAIL / ADMIN_PASSWORD;
     * when the password is not set a random one is generated and printed once.
     */
    public function run(): void
    {
        $email    = env('ADMIN_EMAIL', 'admin@admin.com');
        $password = env('ADMIN_PASSWORD') ?: Str::password(16);

        $admin = User::firstOrCreate(
            ['email' => $email],
            [
                'name'              => 'Admin',
                'password'          => $password,
                'email_verified_at' => now(),
            ]
        );

        $adminRole = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $adminRole->syncPermissions(Permission::all());
        $admin->assignRole($adminRole);

        if ($admin->wasRecentlyCreated && ! env('ADMIN_PASSWORD')) {
            $this->command?->warn("Admin created: {$email} / {$password}  (change it after first login)");
        }
    }
}
