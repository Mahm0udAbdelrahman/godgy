<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * In-app notification stored in the database with Arabic and English text.
 * The API returns the text matching the Accept-Language header.
 */
class AppNotification extends Notification
{
    public function __construct(public array $payload) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return $this->payload;
    }
}
