<?php

namespace App\Services\Gym;

use App\Enums\GymStatusEnum;
use App\Enums\ServiceKindEnum;
use App\Enums\SubscriptionStatusEnum;
use App\Exceptions\BusinessException;
use App\Models\City;
use App\Models\Gym;
use App\Models\GymService;
use App\Models\Service;
use App\Models\Subscription;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\GymRules;
use App\Services\Notifier;
use App\Services\SettingService;
use App\Traits\HasImage;
use Illuminate\Support\Facades\DB;

/**
 * Gym owner: the add-gym wizard (draft → submit for review), photos, open/close and
 * feature switches (contract §8.1, §8.6, §9.6, §9.8).
 */
class GymManagementService
{
    use HasImage;

    public const MAX_PHOTOS = 12;

    /**
     * Feature switches: wire key => [gym column, admin feature setting].
     */
    public const SWITCHES = [
        'plan_freeze' => ['freeze_enabled', 'freeze'],
        'negotiation' => ['negotiation_enabled', 'negotiation'],
        'plan_resale' => ['sale_enabled', 'sale'],
    ];

    public function __construct(private SettingService $settings, private GymRules $rules) {}

    public function create(User $owner, array $data): Gym
    {
        return DB::transaction(function () use ($owner, $data) {
            $gym = Gym::create($this->attributes($data) + [
                'owner_id' => $owner->id,
                'status'   => GymStatusEnum::DRAFT,
            ]);

            $gym->branches()->create([
                'name'      => $this->branchName($data),
                'is_main'   => true,
                'city_id'   => $gym->city_id,
                'region_id' => $gym->region_id,
                'address'   => $gym->address,
            ]);

            return $gym;
        });
    }

    public function update(Gym $gym, array $data): Gym
    {
        return DB::transaction(function () use ($gym, $data) {
            $gym->update($this->attributes($data));

            if (array_key_exists('branch_name', $data)) {
                $main = $gym->branches()->where('is_main', true)->first();
                $main
                    ? $main->update(['name' => $this->branchName($data), 'address' => $gym->address])
                    : $gym->branches()->create(['name' => $this->branchName($data), 'is_main' => true, 'city_id' => $gym->city_id, 'region_id' => $gym->region_id]);
            }

            return $gym->fresh();
        });
    }

    /**
     * draft / rejected / pending_review → pending_review with the wizard's equipment and services.
     *
     * Services are matched to the gym's existing ones by template (catalog key) + name so that ids
     * referenced by bookings, plans and offers stay valid; existing services not sent are paused.
     */
    public function submit(Gym $gym, array $data): Gym
    {
        if ($gym->status === GymStatusEnum::APPROVED) {
            throw new BusinessException(__('This gym is already approved.'));
        }
        if (! $gym->name_ar || ! $gym->region_id) {
            throw BusinessException::field('name', __('Add the gym name and area first.'));
        }

        $resubmitted = $gym->status === GymStatusEnum::REJECTED;
        $lastReason  = (string) $gym->rejection_reason;

        DB::transaction(function () use ($gym, $data) {
            $keep = [];
            foreach ($data['services'] as $setup) {
                $keep[] = $this->upsertService($gym, $setup)->id;
            }
            $gym->services()->whereNotIn('id', $keep)->update(['is_active' => false]);

            $gym->update([
                'equipment'        => array_values(array_unique($data['equipment'] ?? $gym->equipment ?? [])),
                'status'           => GymStatusEnum::PENDING,
                'rejection_reason' => null,
                'submitted_at'     => now(),
            ]);
        });

        $gym = $gym->fresh(['owner', 'region']);
        Notifier::admins($resubmitted ? 'gym_resubmitted' : 'gym_submitted', [
            'gym'      => Notifier::name($gym),
            'area'     => Notifier::name($gym->region),
            'owner'    => (string) $gym->owner?->name,
            'services' => $gym->services()->where('is_active', true)->count(),
            'photos'   => $gym->images()->count(),
            'reason'   => $lastReason,
        ], ['subject' => $gym, 'suffix' => (string) $gym->submitted_at?->timestamp, 'data' => ['gym_id' => $gym->id]]);

        return $gym;
    }

    private function upsertService(Gym $gym, array $setup): GymService
    {
        $kind    = ServiceKindEnum::from($setup['kind']);
        $catalog = ($setup['template'] ?? null) ? Service::where('key', $setup['template'])->first() : null;
        $catalog ??= Service::where('kind', $kind)->where('is_visible', true)->orderBy('sort')->first()
            ?? Service::where('is_visible', true)->orderBy('sort')->first();
        if (! $catalog) {
            throw BusinessException::field('services', __('This service type is not available.'));
        }

        $name    = trim($setup['name']);
        $windows = collect($setup['windows']);

        $service = $gym->services()->where('service_id', $catalog->id)->where('name', $name)->first()
            ?? new GymService(['gym_id' => $gym->id]);

        $service->fill([
            'service_id'          => $catalog->id,
            'kind'                => $kind,
            'name'                => $name,
            'duration_days'       => $kind->defaultDurationDays(),
            'description'         => $setup['description'] ?? $service->description,
            'max_attendance'      => (int) $windows->max('max_attendance'),
            'negotiation_enabled' => (bool) ($setup['negotiation_enabled'] ?? false),
            'min_accepted_price'  => ($setup['negotiation_enabled'] ?? false) ? ($setup['min_accepted_price'] ?? null) : null,
            'is_active'           => true,
        ])->save();

        $service->syncPriceTiers($windows->map(fn ($w) => [
            'tier' => $w['window'], 'starts_at' => $w['from'], 'ends_at' => $w['to'], 'price' => $w['price'],
        ])->all());

        return $service;
    }

    /**
     * @param \Illuminate\Http\UploadedFile[] $photos
     */
    public function addPhotos(Gym $gym, array $photos): void
    {
        if (count($photos) < 1) {
            throw BusinessException::field('images', __('Pick at least one photo.'));
        }
        if ($gym->images()->count() + count($photos) > self::MAX_PHOTOS) {
            throw BusinessException::field('images', __('A gym can have up to :max photos.', ['max' => self::MAX_PHOTOS]));
        }

        foreach ($photos as $photo) {
            $gym->images()->create(['path' => $this->saveImage($photo, 'gyms')]);
        }

        if (! $gym->cover && ($first = $gym->images()->first())) {
            $gym->update(['cover' => $first->path]);
        }
    }

    public function removePhoto(Gym $gym, int $photoId): void
    {
        $image = $gym->images()->find($photoId) ?? throw BusinessException::notFound(__('Photo not found.'));
        if ($gym->cover === $image->path) {
            $gym->update(['cover' => $gym->images()->whereKeyNot($image->id)->value('path')]);
        }
        $this->deleteImage($image->path);
        $image->delete();
    }

    /**
     * GymSwitches.
     */
    public function switches(Gym $gym): array
    {
        return [
            'gym_id'   => $gym->id,
            'is_open'  => (bool) $gym->is_open,
            'switches' => collect(self::SWITCHES)->map(function ($meta, $key) use ($gym) {
                $locked = ! $this->settings->get("feature_{$meta[1]}_enabled");

                return [
                    'key'   => $key,
                    'label' => __("switch.$key"),
                    'note'  => $locked ? __('switch.locked_note') : __("switch.{$key}_note"),
                    'state' => $locked ? 'admin_locked' : ($gym->{$meta[0]} ? 'on' : 'off'),
                ];
            })->values()->all(),
        ];
    }

    public function setSwitch(Gym $gym, string $key, bool $enabled): array
    {
        $meta = self::SWITCHES[$key] ?? throw BusinessException::notFound(__('Unknown switch.'));
        if (! $this->settings->get("feature_{$meta[1]}_enabled")) {
            throw BusinessException::forbidden(__('The admin has locked this setting.'));
        }

        $gym->update([$meta[0] => $enabled]);
        AuditLogger::log('gym_switch_updated', $gym, [], [$key => $enabled]);

        return $this->switches($gym->fresh());
    }

    /**
     * Open / close. While closed nobody can book or subscribe and running plans are frozen for
     * free: on re-opening every running plan is extended by the closed days (not their one freeze).
     */
    public function setOpen(Gym $gym, bool $open): Gym
    {
        if ($gym->is_open === $open) {
            return $gym;
        }

        $days = 0;

        DB::transaction(function () use ($gym, $open, &$days) {
            if (! $open) {
                $gym->closures()->create(['closed_at' => now()]);
                $gym->update(['is_open' => false]);

                return;
            }

            $closure = $gym->closures()->whereNull('opened_at')->latest('closed_at')->lockForUpdate()->first();
            $days    = $closure ? (int) ceil($closure->closed_at->diffInMinutes(now()) / 1440) : 0;

            if ($closure) {
                $closure->update(['opened_at' => now(), 'days' => $days]);
            }

            if ($days > 0) {
                Subscription::where('gym_id', $gym->id)
                    ->where('status', SubscriptionStatusEnum::ACTIVE)
                    ->where('ends_at', '>', $closure->closed_at)
                    ->chunkById(500, function ($subscriptions) use ($days) {
                        foreach ($subscriptions as $subscription) {
                            $subscription->update(['ends_at' => $subscription->ends_at->copy()->addDays($days)]);
                        }
                    });
            }

            $gym->update(['is_open' => true]);
        });

        AuditLogger::log($open ? 'gym_opened' : 'gym_closed', $gym);

        $this->notifyOpen($gym, $open, $days);

        return $gym->fresh();
    }

    /**
     * Plan holders hear their plan is frozen for free / running again; the owner hears when
     * a staff member flipped the switch; the admins see the closure.
     */
    private function notifyOpen(Gym $gym, bool $open, int $days): void
    {
        $name     = Notifier::name($gym);
        $suffix   = (string) now()->timestamp;
        $running  = Subscription::where('gym_id', $gym->id)->running();
        $trainees = User::whereIn('id', (clone $running)->pluck('trainee_id'))->get();

        Notifier::users($trainees, $open ? 'gym_reopened' : 'plan_frozen_gym_closed', ['gym' => $name, 'days' => $days],
            ['subject' => $gym, 'gym' => $gym, 'suffix' => $suffix]);

        $actor = auth()->user();
        Notifier::gym($gym, 'gym_status_changed', [
            'gym'   => $name,
            'by'    => (string) $actor?->name,
            'time'  => \App\Support\GymFacts::now()->format('H:i'),
            'state' => $open ? ['ar' => 'فتح', 'en' => 'opened'] : ['ar' => 'قفل', 'en' => 'closed'],
        ], ['subject' => $gym, 'suffix' => $suffix]);

        if (! $open) {
            $tomorrow = \App\Support\GymFacts::now()->addDay()->toDateString();
            Notifier::admins('gym_closed', [
                'gym'      => $name,
                'plans'    => $running->count(),
                'bookings' => $gym->bookings()->where('status', \App\Enums\BookingStatusEnum::BOOKED)
                    ->whereBetween('booking_date', [\App\Support\GymFacts::today(), $tomorrow])->count(),
            ], ['subject' => $gym, 'suffix' => $suffix, 'data' => ['gym_id' => $gym->id]]);
        }
    }

    private function branchName(array $data): string
    {
        return trim((string) ($data['branch_name'] ?? '')) ?: __('Main branch');
    }

    private function attributes(array $data): array
    {
        $attributes = [];

        if (isset($data['name'])) {
            $attributes['name_ar'] = trim($data['name']);
            $attributes['name_en'] = trim($data['name']);
        }
        if (isset($data['governorate_id'])) {
            $attributes['city_id']    = $data['governorate_id'];
            $attributes['country_id'] = City::findOrFail($data['governorate_id'])->country_id;
        }
        if (array_key_exists('area_id', $data)) {
            $attributes['region_id'] = $data['area_id'];
        }
        if (array_key_exists('equipment', $data)) {
            $attributes['equipment'] = array_values(array_unique($data['equipment'] ?? []));
        }

        foreach (['address', 'opens_at', 'closes_at', 'lat', 'lng', 'phone'] as $field) {
            if (array_key_exists($field, $data)) {
                $attributes[$field] = $data[$field];
            }
        }

        return $attributes;
    }
}
