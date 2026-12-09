<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;

class PermissionSeeder extends Seeder
{
    /**
     * Dashboard permissions: "{module}-{action}". Admin assistants get a subset through roles.
     */
    public const MODULES = [
        'users', 'roles', 'notifications', 'send_notifications', 'gyms', 'trainees',
        'gym_requests', 'topups', 'topup_packages', 'services', 'settings', 'locations',
        'wallets', 'tickets', 'bookings', 'marketing_ads', 'audit_logs',
    ];

    public function run(): void
    {
        foreach (self::MODULES as $module) {
            foreach (['index', 'show', 'create', 'update', 'delete'] as $action) {
                Permission::firstOrCreate(['name' => "{$module}-{$action}", 'guard_name' => 'web']);
            }
        }
    }
}
