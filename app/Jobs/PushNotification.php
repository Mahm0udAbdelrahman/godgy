<?php

namespace App\Jobs;

use App\Helpers\SendNotificationHelper;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Notifications\DatabaseNotification;

/**
 * Sends the FCM push of a stored in-app notification to every phone of the recipient, in
 * each phone's language. Skipped when it was already pushed or read meanwhile (quiet hours).
 * A transport error is retried; tokens FCM reports as unregistered are deleted.
 */
class PushNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [10, 60, 300];

    public function __construct(public string $notificationId, public array $options = [])
    {
    }

    public function handle(SendNotificationHelper $push): void
    {
        $notification = DatabaseNotification::find($this->notificationId);
        if (! $notification || $notification->pushed_at || $notification->read_at) {
            return;
        }

        $user = User::find($notification->notifiable_id);
        if (! $user || ! $user->is_active) {
            return;
        }

        $badge = $user->unreadNotifications()->count();

        if ($push->pushNotification($user, $notification, $badge, $this->options['collapse'] ?? null)) {
            $notification->forceFill(['pushed_at' => now()])->save();
        }
    }
}
