<?php

namespace App\Services\Gym;

use App\Enums\BookingStatusEnum;
use App\Enums\NegotiationStatusEnum;
use App\Enums\ServiceKindEnum;
use App\Enums\WalletTransactionTypeEnum;
use App\Exceptions\BusinessException;
use App\Models\Booking;
use App\Models\Gym;
use App\Models\GymOffer;
use App\Models\GymService;
use App\Models\NegotiationOffer;
use App\Models\Service;
use App\Services\SettingService;
use App\Services\WalletService;
use App\Support\ApiFormat as F;
use App\Support\GymFacts;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Services & pricing (contract §7.8, §8.5) and bundle offers (§7.12, §8.9).
 */
class CatalogService
{
    public function __construct(private SettingService $settings, private WalletService $wallet) {}

    public function saveService(Gym $gym, array $data, ?GymService $gymService = null): GymService
    {
        $kind    = ServiceKindEnum::from($data['kind'] ?? $gymService->kind->value);
        $catalog = ($gymService && $gymService->kind === $kind ? $gymService->service : null)
            ?? Service::where('kind', $kind)->where('is_visible', true)->orderBy('sort')->first()
            ?? Service::where('is_visible', true)->orderBy('sort')->first();
        if (! $catalog) {
            throw BusinessException::field('kind', __('This service type is not available.'));
        }

        return DB::transaction(function () use ($gym, $data, $gymService, $kind, $catalog) {
            $negotiation = (bool) ($data['negotiation_enabled'] ?? $gymService?->negotiation_enabled ?? false);
            $attributes = [
                'service_id'          => $catalog->id,
                'kind'                => $kind,
                'name'                => trim($data['name'] ?? $gymService?->name),
                'duration_days'       => $kind->isSubscription() ? ($data['duration_days'] ?? $kind->defaultDurationDays()) : 1,
                'max_attendance'      => $data['daily_capacity'] ?? $gymService?->max_attendance,
                'negotiation_enabled' => $negotiation,
                'min_accepted_price'  => $negotiation ? ($data['min_accepted_price'] ?? $gymService?->min_accepted_price) : null,
                'is_active'           => $data['is_active'] ?? $gymService?->is_active ?? true,
            ];

            $gymService = $gymService ? tap($gymService)->update($attributes) : $gym->services()->create($attributes);

            if (! empty($data['windows'])) {
                $sent = collect($data['windows'])->pluck('window')->all();
                $gymService->priceTiers()->whereNotIn('tier', $sent)->delete();
                $gymService->syncPriceTiers(array_map(fn ($w) => [
                    'tier' => $w['window'], 'starts_at' => $w['from'], 'ends_at' => $w['to'], 'price' => $w['price'],
                ], $data['windows']));
            }

            return $gymService->load(['service', 'priceTiers']);
        });
    }

    public function setActive(GymService $service, bool $active): GymService
    {
        $service->update(['is_active' => $active]);

        return $service->load(['service', 'priceTiers']);
    }

    /**
     * PUT /owner/gyms/{gym}/negotiation — all rows valid or nothing is saved.
     */
    public function saveNegotiation(Gym $gym, array $rows): void
    {
        $services = $gym->services()->with('priceTiers')->whereIn('id', collect($rows)->pluck('id'))->get()->keyBy('id');

        $errors = [];
        foreach ($rows as $row) {
            $service = $services->get((int) $row['id']) ?? throw BusinessException::notFound(__('Service not found.'));
            $enabled = (bool) $row['negotiation_enabled'];
            $min     = $row['min_accepted_price'] ?? null;
            $lowest  = (int) round((float) $service->priceTiers->min('price'));

            if ($enabled && (! is_numeric($min) || $min <= 0)) {
                $errors["services.{$service->id}.min_accepted_price"] = [__('Set the lowest price you accept.')];
            } elseif ($enabled && $min > $lowest) {
                $errors["services.{$service->id}.min_accepted_price"] = [__("The minimum can't be above the cheapest window (:price).", ['price' => $lowest])];
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        DB::transaction(function () use ($rows, $services) {
            foreach ($rows as $row) {
                $enabled = (bool) $row['negotiation_enabled'];
                $services[(int) $row['id']]->update([
                    'negotiation_enabled' => $enabled,
                    'min_accepted_price'  => $enabled ? $row['min_accepted_price'] : null,
                ]);
            }
        });
    }

    public function negotiationStats(Gym $gym): array
    {
        $month = NegotiationOffer::where('gym_id', $gym->id)->where('negotiable_type', 'gym_service')
            ->where('created_at', '>=', GymFacts::now()->startOfMonth()->utc());

        return [
            'offers_this_month'   => (clone $month)->count(),
            'accepted_this_month' => (clone $month)->where('status', NegotiationStatusEnum::ACCEPTED)->count(),
        ];
    }

    /**
     * ServicePricing.
     */
    public function pricing(GymService $service): array
    {
        return [
            'id'                  => $service->id,
            'name'                => $service->displayName(),
            'kind'                => $service->kind->value,
            'duration_days'       => $service->isSubscription() ? $service->duration_days : null,
            'windows'             => GymFacts::windows($service),
            'daily_capacity'      => (int) $service->max_attendance,
            'negotiation_enabled' => (bool) $service->negotiation_enabled,
            'min_accepted_price'  => F::money($service->min_accepted_price),
            'is_active'           => (bool) $service->is_active,
            'booked_today'        => Booking::where('gym_service_id', $service->id)->whereDate('booking_date', GymFacts::today())
                ->whereIn('status', [BookingStatusEnum::BOOKED, BookingStatusEnum::CHECKED_IN, BookingStatusEnum::CASH_CONFIRMED, BookingStatusEnum::COMPLETED])
                ->count(),
        ];
    }

    /**
     * ServiceTemplate[] from the admin catalog.
     */
    public function templates(): array
    {
        return Service::where('is_visible', true)->orderBy('sort')->get()->map(fn (Service $s) => [
            'key'         => $s->key,
            'name'        => $s->translated('name'),
            'description' => (string) $s->translated('description'),
            'kind'        => $s->kind->value,
            'icon'        => $s->icon,
            'windows'     => [],   // the app fills the suggested tiers itself
        ])->values()->all();
    }

    /**
     * Bundle of exactly three services at a lower price; the publishing fee is debited from the
     * owner's package in the same transaction (402 when the balance can't cover it).
     */
    public function createOffer(Gym $gym, array $data): GymOffer
    {
        $ids      = array_values(array_unique(array_map('intval', $data['service_ids'])));
        $services = $gym->services()->available()->whereIn('id', $ids)->with('priceTiers')->get();
        if (count($ids) !== 3 || $services->count() !== 3) {
            throw BusinessException::field('service_ids', __('Pick exactly 3 services.'));
        }

        $sum = GymFacts::bundleSum($services);
        if ((int) $data['bundle_price'] >= $sum) {
            throw BusinessException::field('bundle_price', __("The bundle price must be lower than the services' total."));
        }

        $fee = (int) round((float) $this->settings->get('offer_publishing_fee'));
        if (! $this->wallet->hasEnough($gym->owner, $fee)) {
            throw BusinessException::insufficientBalance(__("Your package balance can't cover the EGP :fee publishing fee. Top up first.", ['fee' => $fee]));
        }

        return DB::transaction(function () use ($gym, $data, $services, $fee) {
            $days  = (int) $data['duration_days'];
            $until = GymFacts::now()->startOfDay()->addDays($days)->subMinute()->utc();

            $offer = $gym->offers()->create([
                'title'            => $services->map->displayName()->implode(' + '),
                'price'            => $data['bundle_price'],
                'reach'            => $data['reach'],
                'starts_on'        => GymFacts::today(),
                'ends_on'          => $until->copy()->setTimezone(GymFacts::tz())->toDateString(),
                'valid_until'      => $until,
                'booking_method'   => $data['booking_method'] ?? 'app_today_or_tomorrow',
                'duration_days'    => $days,
                'max_attendance'   => $data['max_attendance'] ?? null,
                'show_negotiation' => (bool) ($data['show_negotiation'] ?? false),
                'publishing_fee'   => $fee,
                'is_active'        => true,
            ]);
            $offer->services()->sync($services->pluck('id'));

            $this->wallet->deductCommission($gym, $fee, $offer, __('Offer publishing fee'), WalletTransactionTypeEnum::OFFER_FEE);

            return $offer->load('services.priceTiers', 'gym.region');
        });
    }

    /**
     * OwnerOffer.
     */
    public function ownerOffer(GymOffer $offer): array
    {
        $offer->loadMissing('services.priceTiers');

        return [
            'id'               => $offer->id,
            'gym_id'           => $offer->gym_id,
            'service_ids'      => $offer->services->pluck('id')->values()->all(),
            'service_names'    => $offer->services->map->displayName()->values()->all(),
            'sum_of_prices'    => GymFacts::bundleSum($offer->services),
            'bundle_price'     => F::money($offer->price),
            'reach'            => $offer->reach,
            'valid_until'      => F::timestamp($offer->valid_until ?? $offer->ends_on?->copy()->endOfDay()),
            'publishing_fee'   => F::money($offer->publishing_fee),
            'status'           => $offer->isLive() && (! $offer->ends_on || ! $offer->ends_on->isPast() || $offer->ends_on->isToday()) ? 'live' : 'expired',
            'booking_method'   => $offer->booking_method ?? 'app_today_or_tomorrow',
            'duration_days'    => (int) ($offer->duration_days ?: 1),
            'max_attendance'   => $offer->max_attendance,
            'show_negotiation' => (bool) $offer->show_negotiation,
        ];
    }
}
