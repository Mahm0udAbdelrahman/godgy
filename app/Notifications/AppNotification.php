<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * In-app notification stored in the database with Arabic and English text.
 * The API returns the text matching the Accept-Language header.
 * Rows of the notifications system are written by App\Jobs\SendUserNotification.
 */
class AppNotification extends Notification
{
    /** Payload keys kept in the row's `data` column. */
    public const STORED = ['type', 'title_ar', 'title_en', 'body_ar', 'body_en', 'deep_link', 'gym_id', 'data', 'priority', 'key'];

    public function __construct(public array $payload) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return $this->payload;
    }

    public static function stored(array $payload): array
    {
        return array_intersect_key($payload, array_flip(self::STORED));
    }
}
