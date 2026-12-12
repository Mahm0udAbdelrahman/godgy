<?php

namespace App\Jobs;

use App\Models\User;
use App\Notifications\AppNotification;
use App\Support\QuietHours;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Writes one in-app notification (the source of truth: the bell and the badge read it) and
 * queues its FCM push. Dispatched after the surrounding DB transaction commits, so a
 * rolled-back operation never notifies anyone. The dedupe key makes a retried job or a
 * double-fired event write nothing twice.
 */
class SendUserNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [10, 60, 300];

    /** The user was deleted before the job ran: nothing to send. */
    public bool $deleteWhenMissingModels = true;

    public function __construct(public User $user, public array $payload, public string $dedupeKey)
    {
        $this->afterCommit();
    }

    public function handle(): void
    {
        $now = now();

        DB::table('notifications')->insertOrIgnore([
            'id'              => (string) Str::uuid(),
            'type'            => AppNotification::class,
            'notifiable_type' => $this->user->getMorphClass(),
            'notifiable_id'   => $this->user->getKey(),
            'audience'        => $this->payload['audience'] ?? null,
            'gym_id'          => $this->payload['gym_id'] ?? null,
            'priority'        => $this->payload['priority'] ?? 'normal',
            'dedupe_key'      => $this->dedupeKey,
            'data'            => json_encode(AppNotification::stored($this->payload), JSON_UNESCAPED_UNICODE),
            'read_at'         => null,
            'created_at'      => $now,
            'updated_at'      => $now,
        ]);

        $notification = DatabaseNotification::where('dedupe_key', $this->dedupeKey)->first();
        if (! $notification || $notification->pushed_at || ! ($this->payload['push'] ?? true)) {
            return;
        }

        $delay = null;
        if (($this->payload['priority'] ?? 'normal') === 'low') {
            // at most one low-priority push per user every N hours; the bell still has it
            $hours = (int) config('notifications.low_push_every_hours', 6);
            if ($hours > 0 && ! Cache::add("notify:low-push:{$this->user->id}", 1, now()->addHours($hours))) {
                return;
            }
            $delay = QuietHours::until();
        }

        $push = (new PushNotification($notification->id, Arr::only($this->payload, ['collapse'])))
            ->onQueue(config('notifications.queue'));

        // run inline when this job itself runs inline (a push that must go out before the caller goes on)
        $inline = $this->job === null || $this->job->getConnectionName() === 'sync';

        match (true) {
            $delay !== null => dispatch($push->delay($delay)),
            $inline         => dispatch_sync($push),
            default         => dispatch($push),
        };
    }
}
