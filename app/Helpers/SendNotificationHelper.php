<?php
namespace App\Helpers;

use App\Models\DeviceToken;
use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Log;

/**
 * FCM pushes (HTTP v1 through kreait/firebase-php, service account FIREBASE_CREDENTIALS).
 * When Firebase is not configured the push is skipped; the in-app notification is stored anyway.
 * Bound as a singleton, so a queue worker builds the Firebase client only once.
 *
 * Message shape (docs/NOTIFICATIONS_SYSTEM.md §5): notification + data (all strings), Android
 * channel by priority, the subject as collapse tag / thread, the unread count as iOS badge.
 */
class SendNotificationHelper
{
    private $messaging = null;

    public function configured(): bool
    {
        return class_exists(\Kreait\Firebase\Factory::class) && (bool) config('services.firebase.credentials');
    }

    /**
     * Pushes a stored notification to every phone of the user.
     *
     * @return bool whether at least one phone accepted it
     * @throws \Throwable on a transport error, so the job retries
     */
    public function pushNotification(User $user, DatabaseNotification $notification, int $badge, ?string $collapse = null): bool
    {
        if (! $this->configured()) {
            return false;
        }

        $tokens = DeviceToken::where('user_id', $user->id)->get(['token', 'locale'])->groupBy('locale');
        $sent   = 0;

        foreach ($tokens as $locale => $group) {
            $message = $this->message((array) $notification->data, $locale, [
                'notification_id' => (string) $notification->number,
                'badge'           => $badge,
                'collapse'        => $collapse,
            ]);
            $sent += $this->multicast($message, $group->pluck('token')->all());
        }

        return $sent > 0;
    }

    /**
     * Admin broadcast: one payload to many tokens in one language. Never throws.
     */
    public function sendNotification(array $data, array $tokens, ?string $locale = null): bool
    {
        $tokens = array_values(array_filter($tokens));

        if (empty($tokens) || ! $this->configured()) {
            return false;
        }

        try {
            $lang = ($locale ?? app()->getLocale()) === 'en' ? 'en' : 'ar';
            $sent = 0;
            foreach (array_chunk($tokens, 500) as $chunk) {
                $sent += $this->multicast($this->message($data + ['priority' => 'normal'], $lang, []), $chunk);
            }

            return $sent > 0;
        } catch (\Throwable $e) {
            Log::error('FCM error: ' . $e->getMessage());
            return false;
        }
    }

    private function multicast($message, array $tokens): int
    {
        $this->messaging ??= (new \Kreait\Firebase\Factory)
            ->withServiceAccount(storage_path(config('services.firebase.credentials')))
            ->createMessaging();

        $report = $this->messaging->sendMulticast($message, $tokens);

        // say why FCM refused a phone: a dead token is dropped below, anything else needs a look
        foreach ($report->failures()->getItems() as $failure) {
            Log::warning('FCM refused a push: ' . ($failure->error()?->getMessage() ?? 'unknown'), [
                'token' => substr((string) $failure->target()->value(), 0, 8),
            ]);
        }

        DeviceToken::forget(array_merge($report->invalidTokens(), $report->unknownTokens()));

        return $report->successes()->count();
    }

    private function message(array $data, string $lang, array $extra)
    {
        $lang     = $lang === 'en' ? 'en' : 'ar';
        $priority = $data['priority'] ?? 'normal';
        $channel  = config("notifications.android_channels.$priority", 'godgy_updates');
        $collapse = $extra['collapse'] ?? null;

        // FCM data values must be strings; nested ids are flattened
        $payload = [
            'notification_id' => $extra['notification_id'] ?? '',
            'type'            => (string) ($data['type'] ?? ''),
            'deep_link'       => (string) ($data['deep_link'] ?? ''),
            'gym_id'          => (string) ($data['gym_id'] ?? ''),
        ];
        foreach ((array) ($data['data'] ?? []) as $key => $value) {
            if (is_scalar($value)) {
                $payload[$key] = is_bool($value) ? ($value ? '1' : '0') : (string) $value;
            }
        }

        $android = ['priority' => $priority === 'low' ? 'normal' : 'high', 'notification' => ['channel_id' => $channel]];
        $aps     = [];
        $headers = ['apns-priority' => $priority === 'low' ? '5' : '10'];

        if ($priority !== 'low') {
            $aps['sound'] = 'default';
        }
        if (isset($extra['badge'])) {
            $aps['badge'] = (int) $extra['badge'];
        }
        if ($collapse) {
            $android['notification']['tag'] = $collapse;
            $headers['apns-collapse-id']     = $collapse;
            $aps['thread-id']                = $collapse;
        }

        return \Kreait\Firebase\Messaging\CloudMessage::fromArray([
            'notification' => [
                'title' => (string) ($data['title_' . $lang] ?? ''),
                'body'  => (string) ($data['body_' . $lang] ?? ''),
            ],
            'data'    => $payload,
            'android' => $android,
            'apns'    => ['headers' => $headers, 'payload' => ['aps' => $aps ?: new \stdClass]],
        ]);
    }
}
