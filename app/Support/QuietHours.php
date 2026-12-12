<?php

namespace App\Support;

use Carbon\Carbon;

/**
 * Quiet hours for `low` pushes (config notifications.quiet_hours, gyms' time zone).
 */
class QuietHours
{
    /**
     * When a low-priority push may go out, or null when it may go now.
     */
    public static function until(?Carbon $now = null): ?Carbon
    {
        $window = config('notifications.quiet_hours');
        if (! $window || empty($window['from']) || empty($window['to'])) {
            return null;
        }

        $now   = ($now ?? now())->copy()->setTimezone(GymFacts::tz());
        $time  = $now->format('H:i');
        $from  = $window['from'];
        $to    = $window['to'];
        $quiet = $from > $to ? ($time >= $from || $time < $to) : ($time >= $from && $time < $to);

        if (! $quiet) {
            return null;
        }

        [$h, $m] = array_map('intval', explode(':', $to));
        $end = $now->copy()->setTime($h, $m);

        return ($end->lte($now) ? $end->addDay() : $end)->utc();
    }
}
