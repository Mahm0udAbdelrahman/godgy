<?php

use Illuminate\Support\Facades\Schedule;

/*
| Run the scheduler every minute on the server:
|   * * * * * cd /path/to/project && php artisan schedule:run >> /dev/null 2>&1
*/

Schedule::command('app:expire-operations')->dailyAt('00:10')->withoutOverlapping();
Schedule::command('app:backup-database')->dailyAt('03:00')->withoutOverlapping();
Schedule::command('app:prune-exports')->hourly();
Schedule::command('sanctum:prune-expired --hours=24')->dailyAt('04:00');

// Notifications (docs/NOTIFICATIONS_SYSTEM.md §10): reminders and digests in the gyms' time zone
$tz = config('app.business_timezone', 'Africa/Cairo');
Schedule::command('app:notification-reminders --slot=frequent')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('app:notification-reminders --slot=morning')->dailyAt('08:00')->timezone($tz)->withoutOverlapping();
Schedule::command('app:notification-reminders --slot=evening')->dailyAt('23:00')->timezone($tz)->withoutOverlapping();
Schedule::command('app:prune-notifications')->dailyAt('04:30');
