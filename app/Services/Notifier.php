<?php

namespace App\Services;

use App\Jobs\SendUserNotification;
use App\Models\User;
use Illuminate\Support\Facades\Log;

/**
 * Queues an in-app (database) notification plus an FCM push for each user.
 * The jobs run after the current DB transaction commits, so the request never
 * waits on Firebase. Texts come from lang/{ar,en}/notify.php.
 */
class Notifier
{
    public static function send(User|iterable|null $users, string $key, array $params = [], array $data = []): void
    {
        if (! $users) {
            return;
        }

        $users = $users instanceof User ? [$users] : $users;

        $payload = array_merge($data, [
            'type'     => $key,
            'title_ar' => __("notify.$key.title", $params, 'ar'),
            'body_ar'  => __("notify.$key.body", $params, 'ar'),
            'title_en' => __("notify.$key.title", $params, 'en'),
            'body_en'  => __("notify.$key.body", $params, 'en'),
        ]);

        foreach ($users as $user) {
            try {
                SendUserNotification::dispatch($user, $payload);
            } catch (\Throwable $e) {
                // A failed notification must never break a business operation
                Log::error('Notification failed: ' . $e->getMessage());
            }
        }
    }
}
