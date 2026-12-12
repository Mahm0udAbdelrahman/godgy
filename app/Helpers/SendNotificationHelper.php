<?php
namespace App\Helpers;

use Illuminate\Support\Facades\Log;

class SendNotificationHelper
{
    /**
     * Send a push notification through Firebase Cloud Messaging.
     * Requires kreait/firebase-php and FIREBASE_CREDENTIALS in .env;
     * when they are missing the push is skipped (the database notification is still stored).
     * $locale picks the title/body language (the recipient's); defaults to the app locale.
     * Bound as a singleton, so a queue worker builds the Firebase client only once.
     */
    private $messaging = null;

    public function sendNotification(array $data, array $tokens, ?string $locale = null): bool
    {
        $tokens = array_values(array_filter($tokens));

        if (empty($tokens) || ! class_exists(\Kreait\Firebase\Factory::class) || ! config('services.firebase.credentials')) {
            return false;
        }

        try {
            $this->messaging ??= (new \Kreait\Firebase\Factory)
                ->withServiceAccount(storage_path(config('services.firebase.credentials')))
                ->createMessaging();

            $lang  = ($locale ?? app()->getLocale()) === 'en' ? 'en' : 'ar';
            $title = $data['title_' . $lang] ?? '';
            $body  = $data['body_' . $lang] ?? '';

            $message = \Kreait\Firebase\Messaging\CloudMessage::new()
                ->withNotification(\Kreait\Firebase\Messaging\Notification::create($title, $body))
                ->withData(array_map('strval', $data));

            $this->messaging->sendMulticast($message, $tokens);

            return true;
        } catch (\Throwable $e) {
            Log::error('FCM error: ' . $e->getMessage());
            return false;
        }
    }
}
