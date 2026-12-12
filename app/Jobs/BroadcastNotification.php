<?php

namespace App\Jobs;

use App\Helpers\SendNotificationHelper;
use App\Models\DeviceToken;
use App\Models\User;
use App\Notifications\AppNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Admin broadcast: stores the in-app notification for every active app user of
 * the audience and sends the FCM push in each user's language, 500 users at a time.
 */
class BroadcastNotification implements ShouldQueue
{
    use Queueable;

    /** A retry would store the notifications again, so don't retry. */
    public int $tries = 1;

    /** Keep below the queue's retry_after (660 s, config/queue.php). */
    public int $timeout = 600;

    public function __construct(public array $payload, public string $audience)
    {
        $this->afterCommit();
    }

    public static function recipients(string $audience)
    {
        return User::whereNotNull('type')->where('is_active', true)
            ->when($audience !== 'all', fn ($q) => $q->where('type', $audience));
    }

    public function handle(SendNotificationHelper $push): void
    {
        $notification = new AppNotification($this->payload);

        static::recipients($this->audience)->chunkById(500, function ($users) use ($push, $notification) {
            $now = now();

            // One insert per chunk instead of one per user (same rows the database channel writes)
            DB::table('notifications')->insert($users->map(fn (User $user) => [
                'id'              => (string) Str::uuid(),
                'type'            => AppNotification::class,
                'notifiable_type' => $user->getMorphClass(),
                'notifiable_id'   => $user->getKey(),
                'audience'        => $user->isTrainee() ? 'trainee' : 'gym',
                'priority'        => 'normal',
                'data'            => json_encode($notification->toArray($user), JSON_UNESCAPED_UNICODE),
                'read_at'         => null,
                'created_at'      => $now,
                'updated_at'      => $now,
            ])->all());

            // every phone of every user, in the phone's language
            DeviceToken::whereIn('user_id', $users->modelKeys())->get(['token', 'locale'])
                ->groupBy('locale')
                ->each(fn ($group, $locale) => $push->sendNotification($this->payload, $group->pluck('token')->all(), $locale));
        });
    }
}
