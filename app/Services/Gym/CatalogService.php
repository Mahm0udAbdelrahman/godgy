<?php

namespace App\Services\Gym;

use App\Enums\BookingStatusEnum;
use App\Enums\NegotiationStatusEnum;
use App\Enums\ServiceKindEnum;
use App\Enums\WalletTransactionTypeEnum;
use App\Exceptions\BusinessException;
use App\Models\Booking;
use App\Models\Favorite;
use App\Models\Gym;
use App\Models\GymBlock;
use App\Models\GymOffer;
use App\Models\GymService;
use App\Models\NegotiationOffer;
use App\Models\Service;
use App\Models\User;
use App\Services\Notifier;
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
     * Today's offers (contract §8.9): one offer per item (1–4 services of the gym), each priced at
     * or below the service's regular price. The fee — offer_day_rates[days], else the flat
     * publishing fee — is debited once from the owner's package in the same transaction
     * (402 when the balance can't cover it); every created offer carries it in publishing_fee.
     *
     * @param array<int, array{service_id: int, offer_price: int}> $items
     * @return \Illuminate\Support\Collection<int, GymOffer>
     */
    public function createOffers(Gym $gym, array $items, string $reach, int $days)
    {
        $services = $gym->services()->whereIn('id', array_column($items, 'service_id'))
            ->with(['service', 'priceTiers'])->get()->keyBy('id');

        foreach ($items as $item) {
            $service = $services->get($item['service_id']);
            if (! $service) {
                throw BusinessException::field('service_ids', __('One of the services is not at this gym.'));
            }
            // listed to the owner, but customers can't book it: paused, or its catalog type hidden by admin
            if (! $service->isAvailable()) {
                throw BusinessException::field('service_ids', __(':name is not available for booking right now.', ['name' => $service->displayName()]));
            }
            if ($item['offer_price'] > GymFacts::regularPrice($service)) {
                throw BusinessException::field('offer_price', __("The offer price can't be above the regular price."));
            }
        }

        $fee = $this->settings->offerFee($days);
        if (! $this->wallet->hasEnough($gym->owner, $fee)) {
            throw BusinessException::insufficientBalance(__("Your package balance can't cover the EGP :fee publishing fee. Top up first.", ['fee' => $fee]));
        }

        // the wallet row lock in debit() refuses a balance that dropped meanwhile
        $offers = DB::transaction(function () use ($gym, $items, $services, $reach, $days, $fee) {
            $until  = GymFacts::now()->startOfDay()->addDays($days)->subMinute()->utc();
            $offers = collect($items)->map(function ($item) use ($gym, $services, $reach, $days, $fee, $until) {
                $service = $services->get($item['service_id']);
                $offer   = $gym->offers()->create([
                    'title'            => $service->displayName(),
                    'price'            => $item['offer_price'],
                    'reach'            => $reach,
                    'starts_on'        => GymFacts::today(),
                    'ends_on'          => $until->copy()->setTimezone(GymFacts::tz())->toDateString(),
                    'valid_until'      => $until,
                    'booking_method'   => 'app_today',
                    'duration_days'    => $days,
                    'max_attendance'   => null,
                    'show_negotiation' => false,
                    'publishing_fee'   => $fee,
                    'is_active'        => true,
                ]);
                $offer->services()->sync([$service->id]);

                return $offer;
            });

            if ($fee > 0) {
                $this->wallet->deductCommission($gym, $fee, $offers->first(), __('Offer publishing fee'), WalletTransactionTypeEnum::OFFER_FEE);
            }

            return $offers->each->load('services.priceTiers', 'services.service', 'gym.region');
        });

        $this->notifyOffers($gym, $offers, $services);

        return $offers;
    }

    /**
     * Today's offers reach, by push, the trainees who favourited the gym or visited it in the
     * last 60 days (low priority: quiet hours and the per-user rate limit apply). Everyone
     * else in reach sees them on the Home "Today's offers" card.
     */
    private function notifyOffers(Gym $gym, $offers, $services): void
    {
        $first = $offers->first();
        if (! $first) {
            return;
        }

        $favourites = Favorite::where('favoritable_type', $gym->getMorphClass())->where('favoritable_id', $gym->id)->pluck('user_id');
        $visitors   = Booking::where('gym_id', $gym->id)->where('status', BookingStatusEnum::COMPLETED)
            ->where('updated_at', '>=', now()->subDays(60))->distinct()->pluck('trainee_id');
        $blocked    = GymBlock::where('gym_id', $gym->id)->pluck('trainee_id');

        $trainees = User::trainees()->where('is_active', true)
            ->whereIn('id', $favourites->merge($visitors)->unique()->diff($blocked))
            ->get();

        $service = $services->get($first->services->first()?->id);
        Notifier::users($trainees, 'offer', [
            'gym'     => Notifier::name($gym),
            'service' => (string) $first->title,
            'price'   => (int) round((float) $first->price),
            'regular' => $service ? (int) round(GymFacts::regularPrice($service)) : '',
            'more'    => $offers->count() > 1
                ? ['ar' => ' و' . ($offers->count() - 1) . ' عروض تانية', 'en' => ' and ' . ($offers->count() - 1) . ' more']
                : '',
        ], ['subject' => $gym, 'gym' => $gym, 'suffix' => 'offers-' . GymFacts::today(), 'data' => ['gym_id' => $gym->id]]);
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
            'sum_of_prices'    => GymFacts::offerRegularPrice($offer->services),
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
