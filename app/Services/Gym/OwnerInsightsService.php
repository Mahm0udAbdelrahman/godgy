<?php

namespace App\Services\Gym;

use App\Enums\BookingStatusEnum;
use App\Enums\CashPaymentStatusEnum;
use App\Enums\GymRequestStatusEnum;
use App\Enums\GymRequestTypeEnum;
use App\Enums\SubscriptionStatusEnum;
use App\Enums\TopupStatusEnum;
use App\Enums\WalletTransactionTypeEnum;
use App\Http\Resources\V1\LedgerEntryResource;
use App\Http\Resources\V1\TopUpResource;
use App\Models\Booking;
use App\Models\CashPayment;
use App\Models\CheckIn;
use App\Models\Gym;
use App\Models\GymRequest;
use App\Models\Rating;
use App\Models\Subscription;
use App\Models\TopupRequest;
use App\Models\User;
use App\Services\SettingService;
use App\Services\WalletService;
use App\Support\ApiFormat as F;
use App\Support\GymFacts;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Read models of the owner app: dashboard (§7.5), wallet (§7.11), ledger export,
 * ratings summary (§7.14) and the offer preview header (§7.12).
 */
class OwnerInsightsService
{
    private const COMMISSION_TYPES = ['entry', 'service', 'subscription', 'freeze', 'sale', 'commission'];

    public function __construct(private WalletService $wallets, private SettingService $settings) {}

    public function dashboard(Gym $gym, ?int $branchId): array
    {
        $gym->loadMissing(['branches', 'owner']);
        $branch    = $branchId ? $gym->branches->firstWhere('id', $branchId) : $gym->branches->firstWhere('is_main', true);
        $branchId  = $branchId ? $branch?->id : null;    // numbers are gym-wide unless a branch was asked
        [$from, $to] = $this->todayRange();

        $cash = CashPayment::where('gym_id', $gym->id)->whereBetween('created_at', [$from, $to])
            ->where('status', '!=', CashPaymentStatusEnum::REJECTED)
            ->when($branchId, fn ($q) => $q->whereHasMorph('payable', [Booking::class], fn ($b) => $b->where('branch_id', $branchId)));

        $wallet    = $this->wallets->walletOf($gym->owner);
        $threshold = (int) round((float) $this->settings->get('low_balance_threshold'));
        $balance   = (int) round((float) $wallet->balance);
        $today     = GymFacts::today();
        $tomorrow  = GymFacts::now()->addDay()->toDateString();

        return [
            'gym_id'          => $gym->id,
            'branch_id'       => $branch?->id,
            'gym_name'        => (string) $gym->translated('name'),
            'branch_name'     => (string) $branch?->name,
            'is_open'         => (bool) $gym->is_open,
            'package_balance' => $balance,
            'package_total'   => $this->packageTotal($gym->owner),
            'low_threshold'   => $threshold,
            'is_balance_low'  => $balance <= $threshold,
            'stats'           => [
                'confirmed_entries_today'   => CheckIn::where('gym_id', $gym->id)->whereBetween('created_at', [$from, $to])
                    ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))->count(),
                'cash_received_today'       => (int) round((float) (clone $cash)->sum('amount_received')),
                'commission_deducted_today' => (int) round((float) (clone $cash)->sum('commission_amount')),
                'new_subscriptions_today'   => Subscription::where('gym_id', $gym->id)->whereBetween('starts_at', [$from, $to])
                    ->whereIn('status', [SubscriptionStatusEnum::ACTIVE, SubscriptionStatusEnum::EXPIRED])->count(),
            ],
            'pending_count'        => GymRequest::pending()->where('gym_id', $gym->id)
                ->when($branchId, fn ($q) => $q->where(fn ($b) => $b->where('branch_id', $branchId)->orWhereNull('branch_id')))->count(),
            'active_subscriptions' => Subscription::where('gym_id', $gym->id)->running()->count(),
            'upcoming_bookings'    => Booking::where('gym_id', $gym->id)->whereIn('booking_date', [$today, $tomorrow])
                ->where('status', BookingStatusEnum::BOOKED)->when($branchId, fn ($q) => $q->where('branch_id', $branchId))->count(),
            'recent_operations'    => $this->recentOperations($gym, $branchId),
        ];
    }

    private function recentOperations(Gym $gym, ?int $branchId): array
    {
        $entries = CashPayment::with(['trainee', 'payable'])->where('gym_id', $gym->id)
            ->where('status', '!=', CashPaymentStatusEnum::REJECTED)
            ->when($branchId, fn ($q) => $q->whereHasMorph('payable', [Booking::class], fn ($b) => $b->where('branch_id', $branchId)))
            ->latest()->limit(6)->get()
            ->map(fn (CashPayment $p) => [
                'id'       => $p->id,
                'type'     => $p->payable instanceof Booking ? 'entry' : 'subscription',
                'title'    => ($p->payable instanceof Booking ? __('Entry') : __('New plan')) . ' — ' . $p->trainee?->name,
                'subtitle' => (string) $p->summary,
                'amount'   => (int) round((float) ($p->amount_received ?? $p->amount)),
                'at'       => $p->created_at,
            ]);

        $handled = GymRequest::with('trainee')->where('gym_id', $gym->id)
            ->where('status', GymRequestStatusEnum::CONFIRMED)
            ->whereIn('type', [GymRequestTypeEnum::FREEZE, GymRequestTypeEnum::SUBSCRIPTION, GymRequestTypeEnum::RESALE])
            ->latest('handled_at')->limit(6)->get()
            ->map(fn (GymRequest $r) => [
                'id'       => 1000000 + $r->id,   // distinct from cash payment ids in the same list
                'type'     => $r->type === GymRequestTypeEnum::SUBSCRIPTION ? 'subscription' : $r->type->value,
                'title'    => $r->type->label() . ' — ' . $r->trainee?->name,
                'subtitle' => (string) $r->details,
                'amount'   => (int) round((float) $r->amount),
                'at'       => $r->handled_at ?? $r->updated_at,
            ]);

        return $entries->concat($handled)->sortByDesc('at')->take(6)
            ->map(fn ($op) => ['at' => F::timestamp($op['at'])] + $op)->values()->all();
    }

    public function wallet(User $owner): array
    {
        $wallet    = $this->wallets->walletOf($owner);
        $threshold = (int) round((float) $this->settings->get('low_balance_threshold'));
        $balance   = (int) round((float) $wallet->balance);
        $pending   = TopupRequest::with('package')->where('user_id', $owner->id)->where('status', TopupStatusEnum::PENDING)->latest()->first();
        $month     = $wallet->transactions()->whereIn('type', self::COMMISSION_TYPES)
            ->where('created_at', '>=', GymFacts::now()->startOfMonth()->utc());

        return [
            'balance'               => $balance,
            'is_low'                => $balance <= $threshold,
            'low_threshold'         => $threshold,
            'admin_transfer_number' => (string) $this->settings->get('vodafone_cash_number'),
            'admin_transfer_name'   => (string) $this->settings->get('admin_transfer_name'),
            'package_total'         => $this->packageTotal($owner),
            'last_top_up_at'        => F::timestamp(TopupRequest::where('user_id', $owner->id)->where('status', TopupStatusEnum::APPROVED)->latest('reviewed_at')->first()?->reviewed_at),
            'month_commissions'     => (int) round(abs((float) (clone $month)->sum('amount'))),
            'month_operations'      => (clone $month)->count(),
            'pending_top_up'        => $pending ? (new TopUpResource($pending))->resolve() : null,
        ];
    }

    /**
     * Writes the ledger (optionally one type) as CSV on the public disk.
     *
     * @return array{0: string, 1: int} url and number of rows
     */
    public function exportLedger(User $owner, ?string $type): array
    {
        $rows = $this->wallets->walletOf($owner)->transactions()
            ->when($type, fn ($q, $v) => $q->where('type', $v))
            ->latest('id')->get();

        $out = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF");   // UTF-8 BOM so Excel shows Arabic
        fputcsv($out, ['id', 'date', 'type', 'description', 'note', 'amount', 'balance_after']);
        foreach ($rows as $tx) {
            $entry = (new LedgerEntryResource($tx))->resolve();
            fputcsv($out, [$entry['id'], $entry['created_at'], $entry['type'], $entry['description'], $entry['note'], $entry['amount'], F::money($tx->balance_after)]);
        }
        rewind($out);

        // The file is public, so its name must not be guessable (no owner id or time in it).
        // The scheduler deletes exports after a day (routes/console.php).
        $path = 'exports/ledger-' . Str::random(40) . '.csv';
        Storage::disk('public')->put($path, stream_get_contents($out));
        fclose($out);

        return [F::url($path), $rows->count()];
    }

    public function ratingsSummary(Gym $gym): array
    {
        $counts = Rating::where('gym_id', $gym->id)->where('target', 'gym')
            ->selectRaw('stars, COUNT(*) as n')->groupBy('stars')->pluck('n', 'stars');
        $total = (int) $counts->sum();
        $avg   = $total ? $counts->map(fn ($n, $s) => $n * $s)->sum() / $total : 0;

        return [
            'average'      => round((float) $avg, 1),
            'total'        => $total,
            'distribution' => collect(range(5, 1))->mapWithKeys(fn ($s) => [(string) $s => (int) ($counts[$s] ?? 0)])->all(),
        ];
    }

    /**
     * OfferGymListing.
     */
    public function listing(Gym $gym): array
    {
        $gym->loadMissing(['region', 'city', 'images']);

        return [
            'gym_id'           => $gym->id,
            'id'               => $gym->id,
            'name'             => (string) $gym->translated('name'),
            'cover_url'        => F::url($gym->cover ?? $gym->images->first()?->path),
            'rating'           => round((float) $gym->rating_avg, 1),
            'reviews_count'    => (int) $gym->rating_count,
            'area_name'        => (string) $gym->region?->translated('name'),
            'governorate_name' => (string) $gym->city?->translated('name'),
        ];
    }

    private function packageTotal(User $owner): int
    {
        $last = TopupRequest::where('user_id', $owner->id)->where('status', TopupStatusEnum::APPROVED)->latest('reviewed_at')->first();

        return $last ? (int) round((float) ($last->credit ?: $last->amount)) : 0;
    }

    /**
     * Today in the business timezone, as UTC bounds.
     */
    private function todayRange(): array
    {
        $start = GymFacts::now()->startOfDay();

        return [$start->copy()->utc(), $start->copy()->endOfDay()->utc()];
    }
}
