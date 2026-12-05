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
