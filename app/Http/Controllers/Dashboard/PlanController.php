<?php

namespace App\Http\Controllers\Dashboard;

use App\Enums\FreezeStatusEnum;
use App\Enums\SubscriptionSaleStatusEnum;
use App\Enums\SubscriptionStatusEnum;
use App\Http\Controllers\Controller;
use App\Models\Gym;
use App\Models\GymRequest;
use App\Models\Subscription;
use App\Models\SubscriptionFreeze;
use App\Models\SubscriptionSale;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;

/**
 * Views of the plans (client change request 2026-12, step 11): every subscription with
 * its gym, status, window and check-in days; every freeze with its fee owed or paid; every resale
 * with its buyer, seller, fees and the platform fee. Guarded by the bookings permissions.
 * Read-only, except a resale's seller payout the seller reported or never answered.
 */
class PlanController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:bookings-index'),
            new Middleware('permission:bookings-update', only: ['settlePayout']),
        ];
    }

    public function subscriptions(Request $request)
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::enum(SubscriptionStatusEnum::class)],
            'gym_id' => 'nullable|integer',
            'q'      => 'nullable|string|max:100',
        ]);

        $plans = Subscription::with(['gym', 'trainee', 'freezes', 'sales', 'plan'])
            ->withCount('checkIns')
            ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($filters['gym_id'] ?? null, fn ($q, $v) => $q->where('gym_id', $v))
            ->when($this->term($filters), fn ($q, $v) => $q->whereHas('trainee', fn ($t) => $t
                ->where('name', 'like', "%$v%")->orWhere('phone', 'like', "%$v%")->orWhere('email', 'like', "%$v%")))
            ->latest('id')->paginate(20)->withQueryString();

        return view('dashboard.pages.plans.subscriptions', [
            'plans' => $plans, 'filters' => $filters, 'gyms' => $this->gyms(),
            'statuses' => SubscriptionStatusEnum::cases(),
        ]);
    }

    public function freezes(Request $request)
    {
        $filters = $request->validate([
            'status'     => ['nullable', Rule::enum(FreezeStatusEnum::class)],
            'fee_status' => 'nullable|in:owed,paid',
            'gym_id'     => 'nullable|integer',
        ]);

        $freezes = SubscriptionFreeze::with(['subscription.gym', 'subscription.trainee'])
            ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($filters['fee_status'] ?? null, fn ($q, $v) => $q->where('fee_status', $v))
            ->when($filters['gym_id'] ?? null, fn ($q, $v) => $q->whereHas('subscription', fn ($s) => $s->where('gym_id', $v)))
            ->latest('id')->paginate(20)->withQueryString();

        $pendingUnfreeze = GymRequest::where('requestable_type', (new SubscriptionFreeze)->getMorphClass())
            ->whereIn('requestable_id', $freezes->pluck('id'))->pending()->pluck('requestable_id')->all();

        $owed = (float) SubscriptionFreeze::where('fee_status', SubscriptionFreeze::FEE_OWED)
            ->whereIn('status', [FreezeStatusEnum::ACTIVE, FreezeStatusEnum::AWAITING_UNFREEZE])->sum('fee');

        return view('dashboard.pages.plans.freezes', [
            'freezes' => $freezes, 'filters' => $filters, 'gyms' => $this->gyms(),
            'statuses' => FreezeStatusEnum::cases(), 'pendingUnfreeze' => $pendingUnfreeze, 'owed' => $owed,
        ]);
    }

    public function resales(Request $request)
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::enum(SubscriptionSaleStatusEnum::class)],
            'gym_id' => 'nullable|integer',
            'payout' => 'nullable|in:open,disputed',
        ]);

        $sales = SubscriptionSale::with(['gym', 'seller', 'buyer', 'subscription'])
            ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($filters['gym_id'] ?? null, fn ($q, $v) => $q->where('gym_id', $v))
            ->when(($filters['payout'] ?? null) === 'open', fn ($q) => $q->payoutOpen())
            ->when(($filters['payout'] ?? null) === 'disputed', fn ($q) => $q->payoutDisputed())
            ->latest('id')->paginate(20)->withQueryString();

        $platform = (float) SubscriptionSale::where('status', SubscriptionSaleStatusEnum::COMPLETED)->whereNotNull('booking_id')->sum('platform_fee');

        return view('dashboard.pages.plans.resales', [
            'sales' => $sales, 'filters' => $filters, 'gyms' => $this->gyms(),
            'statuses' => SubscriptionSaleStatusEnum::cases(), 'platform' => $platform,
            'payoutsOpen' => SubscriptionSale::payoutOpen()->count(), 'payoutsDisputed' => SubscriptionSale::payoutDisputed()->count(),
        ]);
    }

    /**
     * The admin checked with both sides: the seller was paid (closes the sale) or wasn't (back to the gym).
     */
    public function settlePayout(Request $request, SubscriptionSale $sale, \App\Services\SellerPayoutService $payouts)
    {
        $data = $request->validate(['paid' => 'required|boolean']);
        $payouts->settle($sale, $request->user(), (bool) $data['paid']);

        return $this->done($data['paid'] ? __('Settled as paid — the sale is closed.') : __('Back to the gym — it must pay the seller.'));
    }

    private function gyms()
    {
        return Gym::orderBy('name_ar')->get(['id', 'name_ar', 'name_en']);
    }

    private function term(array $filters): ?string
    {
        $q = trim((string) ($filters['q'] ?? ''));

        return $q === '' ? null : $q;
    }
}
