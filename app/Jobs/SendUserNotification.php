<?php

namespace App\Jobs;

use App\Helpers\SendNotificationHelper;
use App\Models\User;
use App\Notifications\AppNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Stores one in-app notification and sends its FCM push, off the request.
 * Dispatched after the surrounding DB transaction commits, so a rolled-back
 * operation never notifies anyone.
 */
class SendUserNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [10, 60];

    /** The user was deleted before the job ran: nothing to send. */
    public bool $deleteWhenMissingModels = true;

    public function __construct(public User $user, public array $payload)
    {
        $this->afterCommit();
    }

    public function handle(SendNotificationHelper $push): void
    {
        $this->user->notify(new AppNotification($this->payload));

        // The push never throws (failures are logged), so a retry can't store the notification twice
        $push->sendNotification($this->payload, [$this->user->fcm_token], $this->user->locale);
    }
}
