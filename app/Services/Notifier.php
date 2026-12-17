<?php

namespace App\Services;

use App\Events\AdminNotificationCreated;
use App\Events\AdminNotificationHandled;
use App\Jobs\SendUserNotification;
use App\Models\AdminNotification;
use App\Models\Gym;
use App\Models\GymStaff;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * The one entry point for notifications (docs/NOTIFICATIONS_SYSTEM.md). Each call names a key
 * of config/notifications.php; texts come from lang/{ar,en}/notify.php and are stored in
 * both languages.
 *
 *  - users() / gym() / wallet(): one in-app row per recipient + an FCM push, queued after
 *    the surrounding DB transaction commits (a rolled-back operation notifies nobody)
 *  - admins(): one shared item in the admin dashboard queue, broadcast live
 *  - handled(): the admin item of a fact that was resolved leaves the Open tab
 *
 * Rules: the actor never gets a push about their own action (unless the key is a receipt);
 * one notification per recipient per fact (dedupe key); a notification never breaks the
 * business operation that raised it.
 *
 * Options ($opts):
 *  subject  Model the notification is about (dedupe key, push collapse tag)
 *  gym      Gym (sets gym_id and the {gymId} of the deep link)
 *  id       the {id} of the deep link (a gym request)
 *  data     ids / amounts for the app (`data` of the resource and of the push)
 *  suffix   added to the dedupe key (reminders: the date)
 *  except   the actor (default: the signed-in user)
 *  link     overrides the deep link; prio overrides the priority
 *  branch_id  gym side: only staff of that branch (and gym-wide staff)
 *  sync     store and push now, before the caller continues (staff_removed)
 */
class Notifier
{
    /**
     * Kept for older call sites: same as users().
     */
    public static function send(User|iterable|null $users, string $key, array $params = [], array $opts = []): void
    {
        static::users($users, $key, $params, $opts);
    }

    public static function users(User|iterable|null $users, string $key, array $params = [], array $opts = []): void
    {
        try {
            $def   = static::definition($key);
            $users = collect($users instanceof User ? [$users] : ($users ?? []))
                ->filter(fn ($u) => $u instanceof User && $u->is_active !== false)
                ->unique('id');

            if (! ($def['receipt'] ?? false) && ($actor = static::actor($opts))) {
                $users = $users->reject(fn (User $u) => $u->id === $actor->id);
            }
            if ($users->isEmpty()) {
                return;
            }

            $payload = static::payload($key, $def, $params, $opts);

            foreach ($users as $user) {
                $job = new SendUserNotification($user, $payload, static::dedupeKey($key, $opts, $user->id));
                ($opts['sync'] ?? false) ? dispatch_sync($job) : dispatch($job->onQueue(config('notifications.queue')));
            }
        } catch (\Throwable $e) {
            Log::error("Notification [$key] failed: " . $e->getMessage());
        }
    }

    /**
     * A gym-side fact: the owner plus every active staff member of the gym (and branch)
     * whose permissions include the one the key needs ('owner' = owner only).
     */
    public static function gym(?Gym $gym, string $key, array $params = [], array $opts = []): void
    {
        if (! $gym) {
            return;
        }

        $def = static::definition($key);
        static::users(static::gymRecipients($gym, $def['perm'] ?? null, $opts['branch_id'] ?? null), $key, $params,
            ['gym' => $gym] + $opts + ['audience' => 'gym']);
    }

    /**
     * A fact about an owner's package (it is shared by all their gyms): the owner plus staff
     * with the key's permission at any of the owner's gyms.
     */
    public static function wallet(?User $owner, string $key, array $params = [], array $opts = []): void
    {
        if (! $owner) {
            return;
        }

        $perm  = static::definition($key)['perm'] ?? null;
        $staff = $perm === 'owner' ? collect() : GymStaff::with(['user', 'gym'])
            ->where('is_active', true)
            ->whereHas('gym', fn ($q) => $q->where('owner_id', $owner->id))
            ->get()
            ->filter(fn (GymStaff $s) => ! $perm || $s->hasPermission($perm))
            ->pluck('user');

        static::users(collect([$owner])->merge($staff)->filter(), $key, $params, $opts + ['audience' => 'gym']);
    }

    /**
     * @return Collection<int, User>
     */
    public static function gymRecipients(Gym $gym, ?string $permission, ?int $branchId = null): Collection
    {
        $owner = $gym->relationLoaded('owner') ? $gym->owner : $gym->owner()->first();
        if ($permission === 'owner') {
            return collect([$owner])->filter()->values();
        }

        $staff = GymStaff::with('user')->where('gym_id', $gym->id)->where('is_active', true)
            ->when($branchId, fn ($q, $v) => $q->where(fn ($b) => $b->whereNull('branch_id')->orWhere('branch_id', $v)))
            ->get()
            ->each(fn (GymStaff $s) => $s->setRelation('gym', $gym))
            ->filter(fn (GymStaff $s) => ! $permission || $s->hasPermission($permission))
            ->pluck('user');

        return collect([$owner])->merge($staff)->filter()->unique('id')->values();
    }

    /**
     * One item in the admin dashboard queue (shared by the admin team), written after commit.
     * With `refresh` an item still open is updated instead (e.g. the report count of an ad).
     */
    public static function admins(string $key, array $params = [], array $opts = []): void
    {
        $key = "admin.$key";

        try {
            $def     = static::definition($key);
            $texts   = static::texts($key, $params);
            $subject = $opts['subject'] ?? null;
            $prio    = $opts['prio'] ?? $def['prio'];
            $dedupe  = static::dedupeKey($key, $opts, 'team');
            $route   = array_key_exists('route', $opts) ? $opts['route'] : ($def['route'] ?? null);

            $attributes = $texts + [
                'type'         => $def['type'] ?? $key,
                'priority'     => $prio,
                'data'         => $opts['data'] ?? null,
                'subject_type' => $subject?->getMorphClass(),
                'subject_id'   => $subject?->getKey(),
                'route'        => $route,
                'route_params' => $opts['route_params'] ?? ($subject ? [$subject->getKey()] : []),
                'due_at'       => isset($def['sla']) ? now()->addHours($def['sla']) : null,
            ];

            DB::afterCommit(function () use ($dedupe, $attributes, $opts) {
                try {
                    $item = AdminNotification::firstOrCreate(['dedupe_key' => $dedupe], $attributes);

                    if (! $item->wasRecentlyCreated && ($opts['refresh'] ?? false) && ! $item->handled_at) {
                        $item->update(collect($attributes)->only(['title_ar', 'title_en', 'body_ar', 'body_en', 'priority', 'data'])->all() + ['read_by' => null]);
                    } elseif (! $item->wasRecentlyCreated) {
                        return;
                    }

                    event(new AdminNotificationCreated($item));
                } catch (\Throwable $e) {
                    Log::error('Admin notification failed: ' . $e->getMessage());
                }
            });
        } catch (\Throwable $e) {
            Log::error("Admin notification [$key] failed: " . $e->getMessage());
        }
    }

    /**
     * The fact behind these admin items was resolved (gym reviewed, top-up reviewed, ad reviewed…):
     * they leave the Open tab for every admin.
     */
    public static function handled(string|array $types, Model $subject, ?User $by = null): void
    {
        $by ??= auth()->user();

        DB::afterCommit(function () use ($types, $subject, $by) {
            try {
                AdminNotification::open()->whereIn('type', (array) $types)
                    ->where('subject_type', $subject->getMorphClass())->where('subject_id', $subject->getKey())
                    ->get()
                    ->each(function (AdminNotification $item) use ($by) {
                        $item->update(['handled_at' => now(), 'handled_by' => $by?->id]);
                        event(new AdminNotificationHandled($item));
                    });
            } catch (\Throwable $e) {
                Log::error('Admin notification handling failed: ' . $e->getMessage());
            }
        });
    }

    /* ─── Text helpers: values given as ['ar' => …, 'en' => …] are picked per language ─── */

    /**
     * A model's name in both languages (gyms, services: name_ar / name_en).
     */
    public static function name(?Model $model, string $field = 'name'): array
    {
        $ar = (string) ($model?->{$field . '_ar'} ?? $model?->{$field} ?? '');

        return ['ar' => $ar, 'en' => (string) ($model?->{$field . '_en'} ?: $ar)];
    }

    public static function date(?CarbonInterface $date): array
    {
        if (! $date) {
            return ['ar' => '', 'en' => ''];
        }
        $local = $date->copy()->setTimezone(\App\Support\GymFacts::tz());

        return ['ar' => $local->copy()->locale('ar')->translatedFormat('j F Y'), 'en' => $local->format('j M Y')];
    }

    /**
     * "today" / "tomorrow" / the date, in the gyms' time zone.
     */
    public static function day(?CarbonInterface $date): array
    {
        if (! $date) {
            return ['ar' => '', 'en' => ''];
        }
        $day   = $date->copy()->setTimezone(\App\Support\GymFacts::tz())->toDateString();
        $today = \App\Support\GymFacts::now();

        return match ($day) {
            $today->toDateString()                  => ['ar' => 'النهارده', 'en' => 'today'],
            $today->copy()->addDay()->toDateString() => ['ar' => 'بكرة', 'en' => 'tomorrow'],
            default                                 => static::date($date),
        };
    }

    /**
     * " Reason: …" (or nothing) to append to a body.
     */
    public static function reason(?string $reason): array
    {
        $reason = trim((string) $reason);

        return $reason === ''
            ? ['ar' => '', 'en' => '']
            : ['ar' => ' السبب: ' . $reason, 'en' => ' Reason: ' . $reason];
    }

    /**
     * A translated label in both languages (enum labels, plan kinds…).
     */
    public static function label(string $translationKey): array
    {
        return ['ar' => __($translationKey, [], 'ar'), 'en' => __($translationKey, [], 'en')];
    }

    /* ─── internals ─── */

    public static function definition(string $key): array
    {
        // Not config("notifications.types.$key"): the dots in admin keys
        // ("admin.balance_low") would be read as nesting and never match.
        $def = config('notifications.types', [])[$key] ?? null;
        if (! $def) {
            throw new \InvalidArgumentException("Unknown notification key [$key].");
        }

        return $def;
    }

    private static function actor(array $opts): ?User
    {
        if (array_key_exists('except', $opts)) {
            return $opts['except'];
        }

        try {
            $user = auth()->user();
        } catch (\Throwable) {
            $user = null;
        }

        return $user instanceof User ? $user : null;
    }

    private static function texts(string $key, array $params): array
    {
        $out = [];
        foreach (['ar', 'en'] as $lang) {
            $p = array_map(fn ($v) => is_array($v) ? (string) ($v[$lang] ?? reset($v)) : (string) $v, $params);
            $out["title_$lang"] = trim(__("notify.$key.title", $p, $lang));
            $out["body_$lang"]  = trim(preg_replace('/\s+/u', ' ', __("notify.$key.body", $p, $lang)));
        }

        return $out;
    }

    private static function payload(string $key, array $def, array $params, array $opts): array
    {
        $gym     = $opts['gym'] ?? null;
        $subject = $opts['subject'] ?? null;
        $link    = array_key_exists('link', $opts) ? $opts['link'] : ($def['link'] ?? null);
        if ($link) {
            $link = strtr($link, ['{gymId}' => (string) ($gym?->id ?? $opts['data']['gym_id'] ?? ''), '{id}' => (string) ($opts['id'] ?? '')]);
            // a path still missing an id falls back to the bell list
            $link = str_contains($link, '//') || str_ends_with($link, '/') ? null : $link;
        }

        return static::texts($key, $params) + [
            'key'       => $key,
            'type'      => $def['type'] ?? $key,
            'priority'  => $opts['prio'] ?? $def['prio'],
            'push'      => $def['push'] ?? true,
            'audience'  => $opts['audience'] ?? 'trainee',
            'deep_link' => $link,
            'gym_id'    => $gym?->id,
            'data'      => array_filter($opts['data'] ?? [], fn ($v) => $v !== null),
            'collapse'  => $opts['collapse'] ?? ($subject ? Str::kebab(class_basename($subject)) . '-' . $subject->getKey() : null),
        ];
    }

    private static function dedupeKey(string $key, array $opts, int|string $recipient): string
    {
        $subject = $opts['subject'] ?? null;
        $parts   = [$key, $subject ? class_basename($subject) . ':' . $subject->getKey() : 'none', $recipient];
        if (! empty($opts['suffix'])) {
            $parts[] = $opts['suffix'];
        } elseif (! $subject) {
            // a fact with no subject is never a duplicate of an earlier one
            $parts[] = (string) Str::ulid();
        }

        $dedupe = implode(':', $parts);

        return strlen($dedupe) > 191 ? substr($dedupe, 0, 150) . ':' . sha1($dedupe) : $dedupe;
    }
}
