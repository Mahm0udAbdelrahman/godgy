<?php

namespace App\Console\Commands;

use App\Models\AdminNotification;
use App\Models\DeviceToken;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Nightly: read notifications older than 90 days, unread older than 180, handled admin
 * items older than 90, and phones not seen for 60 days (config notifications.retention_days).
 */
class PruneNotifications extends Command
{
    protected $signature = 'app:prune-notifications';

    protected $description = 'Delete old notifications and stale device tokens';

    public function handle(): int
    {
        $days = config('notifications.retention_days');

        $read   = DB::table('notifications')->whereNotNull('read_at')->where('created_at', '<', now()->subDays($days['read']))->delete();
        $unread = DB::table('notifications')->whereNull('read_at')->where('created_at', '<', now()->subDays($days['unread']))->delete();
        $admin  = AdminNotification::whereNotNull('handled_at')->where('handled_at', '<', now()->subDays($days['admin_handled']))->delete();
        $tokens = DeviceToken::where('last_seen_at', '<', now()->subDays(60))->delete();

        $this->info("Pruned: {$read} read, {$unread} unread, {$admin} admin items, {$tokens} device tokens.");

        return self::SUCCESS;
    }
}
