<?php

namespace App\Services\Gym;

use App\Enums\BookingStatusEnum;
use App\Enums\NegotiationStatusEnum;
use App\Enums\PlatformTransactionTypeEnum;
use App\Enums\PriceTierEnum;
use App\Enums\ServiceCategoryEnum;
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
use App\Models\PlatformTransaction;
use App\Models\Service;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Notifier;
use App\Services\SettingService;
use App\Services\WalletService;
use App\Support\ApiFormat as F;
use App\Support\GymFacts;
use App\Traits\HasImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Services & pricing (contract §7.8, §8.5) and bundle offers (§7.12, §8.9).
 */
class CatalogService
{
    use HasImage;

    public function __construct(private SettingService $settings, private WalletService $wallet) {}

    /**
     * Adds or edits a gym service. The service is always an admin catalog row (`template` key,
     * fixed once created) — a gym can't name its own; one gym offers a row once per kind.
     */
    public function saveService(Gym $gym, array $data, ?GymService $gymService = null): GymService
    {
        $catalog = $gymService?->service
            ?? Service::where('key', (string) ($data['template'] ?? ''))->where('is_visible', true)->first();
        if (! $catalog) {
            throw BusinessException::field('template', __('Pick a service from the list.'));
        }
        $kind = ServiceKindEnum::from($data['kind'] ?? $gymService?->kind->value ?? $catalog->kind->value);

        $taken = $gym->services()->where('service_id', $catalog->id)->where('kind', $kind->value)
            ->when($gymService, fn ($q) => $q->whereKeyNot($gymService->id))->exists();
        if ($taken) {
            throw BusinessException::field('template', __('This service is already at your gym.'));
        }

        return DB::transaction(function () use ($gym, $data, $gymService, $kind, $catalog) {
            $negotiation = (bool) ($data['negotiation_enabled'] ?? $gymService?->negotiation_enabled ?? false);
            $attributes = [
                'service_id'          => $catalog->id,
                'kind'                => $kind,
                'name'                => null,   // the catalog names it, in the reader's language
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
            'template'            => $service->service?->key,
            'category'            => ServiceCategoryEnum::forKind($service->kind)->value,
            'name'                => $service->displayName(),
            'kind'                => $service->kind->value,
            'window_kinds'        => PriceTierEnum::valuesFor($service->kind),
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
        return Service::where('is_visible', true)->orderBy('category')->orderBy('sort')->get()->map(function (Service $s) {
            $category = $s->category ?? ServiceCategoryEnum::forKind($s->kind);
            // a subscription row is offered as a monthly or a quarterly plan; a visit row keeps its kind
            $kinds = $category === ServiceCategoryEnum::SUBSCRIPTION ? $category->kinds() : [$s->kind->value];

            return [
                'key'          => $s->key,
                'name'         => $s->translated('name'),
                'description'  => (string) $s->translated('description'),
                'category'     => $category->value,
                'kind'         => in_array($s->kind->value, $kinds, true) ? $s->kind->value : $kinds[0],
                'kinds'        => $kinds,
                'window_kinds' => PriceTierEnum::valuesFor(ServiceKindEnum::from($kinds[0])),
                'icon'         => $s->icon,
                'windows'      => [],   // the app fills the suggested tiers itself
            ];
        })->values()->all();
    }

    /**
     * Today's offers (contract §8.9): one offer per item (1–4 services of the gym), each priced at
     * or below the service's regular price. The fee — offer_day_rates[days], else the flat
     * publishing fee — is paid once for all of them; every created offer carries it in publishing_fee.
     *
     * - `package` (default): debited from the owner's package in the same transaction (402 when the
     *   balance can't cover it); the offers go live at once.
     * - `vodafone_cash` / `insta_pay` / `manual_transfer`: nothing is debited; the offers wait as
     *   `pending` (one `batch`) until the admin checks the transfer and publishes or rejects them.
     *
     * @param array<int, array{service_id: int, offer_price: int}> $items
     * @param array{payment_method?: ?string, transfer_reference?: ?string, receipt?: mixed} $payment
     * @return \Illuminate\Support\Collection<int, GymOffer>
     */
    public function createOffers(Gym $gym, array $items, string $reach, int $days, array $payment = [])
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

        $fee    = $this->settings->offerFee($days);
        $method = match (true) {
            $fee <= 0 => 'free',
            in_array($payment['payment_method'] ?? null, GymOffer::TRANSFER_METHODS, true) => $payment['payment_method'],
            default   => 'package',
        };
        $transfer = in_array($method, GymOffer::TRANSFER_METHODS, true);

        if ($method === 'package' && ! $this->wallet->hasEnough($gym->owner, $fee)) {
            throw BusinessException::insufficientBalance(__("Your package balance can't cover the EGP :fee publishing fee. Top up first.", ['fee' => $fee]));
        }

        $receipt = ($transfer && ($payment['receipt'] ?? null) instanceof UploadedFile) ? $this->saveImage($payment['receipt'], 'receipts') : null;
        $batch   = (string) Str::uuid();

        // the wallet row lock in debit() refuses a balance that dropped meanwhile
        $offers = DB::transaction(function () use ($gym, $items, $services, $reach, $days, $fee, $method, $transfer, $payment, $receipt, $batch) {
            $until  = GymFacts::now()->startOfDay()->addDays($days)->subMinute()->utc();
            $offers = collect($items)->map(function ($item) use ($gym, $services, $reach, $days, $fee, $until, $method, $transfer, $payment, $receipt, $batch) {
                $service = $services->get($item['service_id']);
                $offer   = $gym->offers()->create([
                    'title'              => $service->displayName(),
                    'price'              => $item['offer_price'],
                    'reach'              => $reach,
                    'starts_on'          => GymFacts::today(),
                    'ends_on'            => $until->copy()->setTimezone(GymFacts::tz())->toDateString(),
                    'valid_until'        => $until,
                    'booking_method'     => 'app_today',
                    'duration_days'      => $days,
                    'max_attendance'     => null,
                    'show_negotiation'   => false,
                    'publishing_fee'     => $fee,
                    'is_active'          => ! $transfer,
                    'status'             => $transfer ? GymOffer::PENDING : GymOffer::PUBLISHED,
                    'payment_method'     => $method,
                    'transfer_reference' => $transfer ? (trim((string) ($payment['transfer_reference'] ?? '')) ?: null) : null,
                    'receipt'            => $receipt,
                    'batch'              => $batch,
                ]);
                $offer->services()->sync([$service->id]);

                return $offer;
            });

            if ($method === 'package') {
                $this->wallet->deductCommission($gym, $fee, $offers->first(), __('Offer publishing fee'), WalletTransactionTypeEnum::OFFER_FEE);
            }

            return $offers->each->load('services.priceTiers', 'services.service', 'gym.region');
        });

        if ($transfer) {
            $first = $offers->first();
            Notifier::admins('offer_submitted_transfer', [
                'gym'       => Notifier::name($gym),
                'count'     => $offers->count(),
                'days'      => $days,
                'fee'       => (int) round((float) $fee),
                'method'    => ['ar' => __('enums.' . $method, [], 'ar'), 'en' => __('enums.' . $method, [], 'en')],
                'reference' => (string) ($first->transfer_reference ?: '—'),
            ], ['subject' => $first, 'route_params' => [], 'data' => ['gym_id' => $gym->id, 'offer_id' => $first->id, 'amount' => (int) round((float) $fee)]]);

            return $offers;
        }

        $this->notifyOffers($gym, $offers, $services);

        return $offers;
    }

    /**
     * Admin confirms the transfer of a pending offer batch: the offers go live from now for their
     * duration_days, the fee is recorded as platform revenue, and the owner + trainees are told.
     *
     * @return \Illuminate\Support\Collection<int, GymOffer>
     */
    public function publishOffers(GymOffer $offer)
    {
        $offers = $this->pendingBatch($offer);

        DB::transaction(function () use ($offers) {
            $first = $offers->first();
            $until = GymFacts::now()->startOfDay()->addDays((int) ($first->duration_days ?: 1))->subMinute()->utc();

            foreach ($offers as $o) {
                $o->update([
                    'status'      => GymOffer::PUBLISHED,
                    'is_active'   => true,
                    'starts_on'   => GymFacts::today(),
                    'ends_on'     => $until->copy()->setTimezone(GymFacts::tz())->toDateString(),
                    'valid_until' => $until,
                    'reviewed_at' => now(),
                ]);
            }

            if ((float) $first->publishing_fee > 0) {
                PlatformTransaction::create([
                    'type'           => PlatformTransactionTypeEnum::OFFER_FEE,
                    'amount'         => round((float) $first->publishing_fee, 2),
                    'user_id'        => $first->gym->owner_id,
                    'gym_id'         => $first->gym_id,
                    'reference_type' => $first->getMorphClass(),
                    'reference_id'   => $first->id,
                    'description'    => 'Offer publishing fee (manual transfer)',
                ]);
            }

            AuditLogger::log('offers_published', $first, [], ['batch' => $first->batch, 'offers' => $offers->pluck('id')->all()]);
        });

        $offers->each->refresh();
        $first = $offers->first();
        Notifier::gym($first->gym, 'offer_live', [
            'count' => $offers->count(),
            'until' => Notifier::date($first->valid_until),
        ], ['subject' => $first, 'data' => ['gym_id' => $first->gym_id]]);
        Notifier::handled('offer_submitted', $first);

        $services = $first->gym->services()->with(['service', 'priceTiers'])
            ->whereIn('id', $offers->flatMap(fn ($o) => $o->services->pluck('id')))->get()->keyBy('id');
        $this->notifyOffers($first->gym, $offers->each->load('services'), $services);

        return $offers;
    }

    /**
     * Admin rejects a pending offer batch (transfer not found / wrong amount). Nothing was debited
     * from the package, so nothing is refunded here: the admin settles the transfer outside the app.
     *
     * @return \Illuminate\Support\Collection<int, GymOffer>
     */
    public function rejectOffers(GymOffer $offer, ?string $note)
    {
        $offers = $this->pendingBatch($offer);

        DB::transaction(function () use ($offers, $note) {
            foreach ($offers as $o) {
                $o->update(['status' => GymOffer::REJECTED, 'is_active' => false, 'admin_note' => $note, 'reviewed_at' => now()]);
            }
            AuditLogger::log('offers_rejected', $offers->first(), [], ['batch' => $offers->first()->batch, 'note' => $note]);
        });

        $first = $offers->first();
        Notifier::gym($first->gym, 'offer_rejected', [
            'count'  => $offers->count(),
            'reason' => Notifier::reason($note),
        ], ['subject' => $first, 'data' => ['gym_id' => $first->gym_id]]);
        Notifier::handled('offer_submitted', $first);

        return $offers;
    }

    /**
     * @return \Illuminate\Support\Collection<int, GymOffer>
     */
    private function pendingBatch(GymOffer $offer)
    {
        if (! $offer->isPending()) {
            throw new BusinessException(__('This offer was already reviewed.'));
        }

        return GymOffer::with(['gym', 'services'])
            ->when($offer->batch, fn ($q) => $q->where('batch', $offer->batch), fn ($q) => $q->whereKey($offer->id))
            ->where('status', GymOffer::PENDING)
            ->oldest('id')
            ->get();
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
    public function updateOffer(GymOffer $offer, array $data): GymOffer
    {
        if ($offer->status === GymOffer::REJECTED || ($offer->valid_until && $offer->valid_until->isPast())) {
            throw BusinessException::field('offer_price', __('This offer has ended — it can only be deleted.'));
        }
        $offer->loadMissing('services.priceTiers', 'services.service');
        if (array_key_exists('offer_price', $data)) {
            foreach ($offer->services as $service) {
                if ($data['offer_price'] > GymFacts::regularPrice($service)) {
                    throw BusinessException::field('offer_price', __("The offer price can't be above the regular price."));
                }
            }
            $offer->price = $data['offer_price'];
        }
        if (array_key_exists('reach', $data)) {
            $offer->reach = $data['reach'];
        }
        $offer->save();

        return $offer->refresh()->load('services.priceTiers', 'services.service');
    }

    public function deleteOffer(GymOffer $offer): void
    {
        DB::transaction(function () use ($offer) {
            $offer->services()->detach();
            $offer->delete();
        });
    }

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
            'status'           => match (true) {
                $offer->status === GymOffer::PENDING  => 'pending',
                $offer->status === GymOffer::REJECTED => 'rejected',
                $offer->isLive() && (! $offer->ends_on || ! $offer->ends_on->isPast() || $offer->ends_on->isToday()) => 'live',
                default => 'expired',
            },
            'payment_method'   => $offer->payment_method ?? 'package',
            'admin_note'       => $offer->admin_note,
            'booking_method'   => $offer->booking_method ?? 'app_today_or_tomorrow',
            'duration_days'    => (int) ($offer->duration_days ?: 1),
            'max_attendance'   => $offer->max_attendance,
            'show_negotiation' => (bool) $offer->show_negotiation,
        ];
    }
}
