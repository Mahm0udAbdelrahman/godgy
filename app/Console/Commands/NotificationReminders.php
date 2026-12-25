<?php

namespace App\Console\Commands;

use App\Enums\BookingStatusEnum;
use App\Enums\FreezeStatusEnum;
use App\Enums\GymRequestTypeEnum;
use App\Enums\MarketingAdStatusEnum;
use App\Enums\SubscriptionStatusEnum;
use App\Models\AdminNotification;
use App\Models\Booking;
use App\Models\CashPayment;
use App\Models\Gym;
use App\Models\GymOffer;
use App\Models\GymRequest;
use App\Models\MarketingAd;
use App\Models\Subscription;
use App\Models\SubscriptionFreeze;
use App\Models\User;
use App\Models\Wallet;
use App\Events\AdminNotificationCreated;
use App\Services\Notifier;
use App\Services\WalletService;
use App\Support\GymFacts;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

/**
 * Scheduled notifications (docs/NOTIFICATIONS_SYSTEM.md §10). Every one carries a dedupe key with
 * its date, so a run that repeats (or overlaps) never notifies twice.
 *
 *   --slot=frequent  every 15 min: booking reminder, cash approval reminders, rate the visit,
 *                    requests waiting, offers ended, admin SLA escalation
 *   --slot=morning   08:00: plan expiring / expired / activation pending, freeze starts / ends,
 *                    ad ends today, low balance, seller payouts not confirmed, plans ending this week (Sunday), admin digest
 *   --slot=evening   23:00: the gym's daily summary
 */
class NotificationReminders extends Command
{
    protected $signature = 'app:notification-reminders {--slot=frequent : frequent | morning | evening}';

    protected $description = 'Send the scheduled notifications (reminders, digests, admin SLA)';

    public function handle(WalletService $wallets): int
    {
        match ($this->option('slot')) {
            'morning' => $this->morning($wallets),
            'evening' => $this->dailySummaries(),
            default   => $this->frequent(),
        };

        return self::SUCCESS;
    }

    private function frequent(): void
    {
        $now   = GymFacts::now();
        $today = $now->toDateString();

        // 60 min before the booked window starts (visits; a plan has its own activation reminder)
        Booking::with(['gym', 'trainee', 'gymService.service', 'gymOffer'])
            ->where('status', BookingStatusEnum::BOOKED)
            ->whereNull('subscription_id')->whereNull('subscription_sale_id')
            ->whereDate('booking_date', $today)
            ->whereBetween('window_starts_at', [$now->format('H:i:s'), $now->copy()->addMinutes(60)->format('H:i:s')])
            ->each(fn (Booking $b) => Notifier::users($b->trainee, 'booking_reminder', [
                'gym'  => Notifier::name($b->gym),
                'from' => substr((string) $b->window_starts_at, 0, 5),
                'code' => $b->code,
            ], ['subject' => $b, 'suffix' => $today, 'data' => ['booking_id' => $b->id]]));

        // the amount waits for the trainee: after 2 h, then once more at 20:00
        Booking::with(['gym', 'trainee'])
            ->where('status', BookingStatusEnum::CASH_CONFIRMED)
            ->where('cash_confirmed_at', '<=', now()->subHours(2))
            ->each(function (Booking $b) use ($now) {
                $amount = (int) round((float) (CashPayment::where('payable_type', $b->getMorphClass())->where('payable_id', $b->id)
                    ->latest('id')->value('amount_received') ?? $b->price));
                $params = ['gym' => Notifier::name($b->gym), 'amount' => $amount];
                $opts   = ['subject' => $b, 'data' => ['booking_id' => $b->id, 'amount' => $amount]];

                Notifier::users($b->trainee, 'cash_approval_reminder', $params, $opts + ['suffix' => 'first']);
                if ($now->hour >= 20) {
                    Notifier::users($b->trainee, 'cash_approval_reminder', $params, $opts + ['suffix' => 'evening-' . $now->toDateString()]);
                }
            });

        // 1 h after the visit closed, if not rated yet (within a day)
        Booking::with(['gym', 'trainee'])
            ->where('status', BookingStatusEnum::COMPLETED)
            ->whereBetween('updated_at', [now()->subDay(), now()->subHour()])
            ->whereDoesntHave('review')
            ->each(fn (Booking $b) => Notifier::users($b->trainee, 'rate_visit', ['gym' => Notifier::name($b->gym)],
                ['subject' => $b, 'data' => ['booking_id' => $b->id]]));

        $this->requestsWaiting($today);
        $this->offersEnded();
        $this->escalate();
    }

    /**
     * One digest per gym and day of the requests open for more than 2 h.
     */
    private function requestsWaiting(string $today): void
    {
        GymRequest::pending()
            ->where('type', '!=', GymRequestTypeEnum::BOOKING)
            ->where('created_at', '<=', now()->subHours(2))
            ->selectRaw('gym_id, type, COUNT(*) as total')
            ->groupBy('gym_id', 'type')
            ->get()
            ->groupBy('gym_id')
            ->each(function ($rows, $gymId) use ($today) {
                $gym = Gym::find($gymId);
                if (! $gym) {
                    return;
                }
                $parts = $rows->map(fn ($r) => ['n' => (int) $r->total, 'type' => $r->type instanceof \BackedEnum ? $r->type->value : $r->type]);
                Notifier::gym($gym, 'requests_waiting', [
                    'count' => $parts->sum('n'),
                    'list'  => [
                        'ar' => $parts->map(fn ($p) => $p['n'] . ' ' . __('enums.' . $p['type'], [], 'ar'))->implode('، '),
                        'en' => $parts->map(fn ($p) => $p['n'] . ' ' . __('enums.' . $p['type'], [], 'en'))->implode(', '),
                    ],
                ], ['subject' => $gym, 'suffix' => 'waiting-' . $today, 'except' => null]);
            });
    }

    private function offersEnded(): void
    {
        GymOffer::with('gym')
            ->where('status', GymOffer::PUBLISHED)
            ->whereNotNull('valid_until')
            ->whereBetween('valid_until', [now()->subDay(), now()])
            ->get()
            ->groupBy(fn (GymOffer $o) => $o->gym_id . '|' . $o->valid_until->toDateString())
            ->each(function ($offers) {
                $first    = $offers->first();
                $bookings = Booking::whereIn('gym_offer_id', $offers->pluck('id'))->whereNotIn('status', [BookingStatusEnum::CANCELLED])->count();
                Notifier::gym($first->gym, 'offer_expired', ['bookings' => $bookings],
                    ['subject' => $first, 'except' => null, 'data' => ['gym_id' => $first->gym_id]]);
            });
    }

    /**
     * Admin items open past their SLA are re-raised as high, once.
     */
    private function escalate(): void
    {
        AdminNotification::open()->whereNull('escalated_at')->whereNotNull('due_at')->where('due_at', '<=', now())
            ->each(function (AdminNotification $item) {
                $item->update(['priority' => 'high', 'escalated_at' => now(), 'read_by' => null]);
                event(new AdminNotificationCreated($item));
            });
    }

    private function morning(WalletService $wallets): void
    {
        $now   = GymFacts::now();
        $today = $now->toDateString();

        // 3 days and 1 day before the plan ends (only plans that can be renewed)
        foreach ([3, 1] as $days) {
            $day = $now->copy()->addDays($days);
            Subscription::with(['trainee', 'gym', 'plan'])
                ->where('status', SubscriptionStatusEnum::ACTIVE)
                ->whereBetween('ends_at', [$day->copy()->startOfDay()->utc(), $day->copy()->endOfDay()->utc()])
                // a renewal already waiting for the gym needs no reminder
                ->whereNotIn('id', Subscription::where('status', SubscriptionStatusEnum::PENDING_PAYMENT)->whereNotNull('parent_id')->select('parent_id'))
                ->each(function (Subscription $s) use ($days) {
                    if (! $s->plan?->isAvailable()) {
                        return;
                    }
                    Notifier::users($s->trainee, 'plan_expiring', [
                        'plan' => Notifier::label('enums.' . $s->type->value),
                        'gym'  => Notifier::name($s->gym),
                        'date' => Notifier::date($s->ends_at),
                    ], ['subject' => $s, 'suffix' => "d$days", 'data' => ['subscription_id' => $s->id]]);
                });
        }

        // ended since yesterday's run
        Subscription::with(['trainee', 'gym'])
            ->whereIn('status', [SubscriptionStatusEnum::ACTIVE, SubscriptionStatusEnum::EXPIRED])
            ->whereBetween('ends_at', [now()->subDay(), now()])
            ->each(fn (Subscription $s) => Notifier::users($s->trainee, 'plan_expired', [
                'plan' => Notifier::label('enums.' . $s->type->value),
                'gym'  => Notifier::name($s->gym),
            ], ['subject' => $s, 'data' => ['subscription_id' => $s->id]]));

        // bought but still not paid at the gym after 3 days
        Subscription::with(['trainee', 'gym'])
            ->where('status', SubscriptionStatusEnum::PENDING_PAYMENT)
            ->whereBetween('created_at', [now()->subDays(4), now()->subDays(3)])
            ->each(fn (Subscription $s) => Notifier::users($s->trainee, 'plan_activation_pending', [
                'plan' => Notifier::label('enums.' . $s->type->value),
                'gym'  => Notifier::name($s->gym),
            ], ['subject' => $s, 'data' => ['subscription_id' => $s->id]]));

        // freezes starting today / ending tomorrow
        SubscriptionFreeze::with(['subscription.trainee', 'subscription.gym'])
            ->where('status', FreezeStatusEnum::ACTIVE)
            ->whereBetween('starts_at', [$now->copy()->startOfDay()->utc(), $now->copy()->endOfDay()->utc()])
            ->each(fn (SubscriptionFreeze $f) => Notifier::users($f->subscription->trainee, 'freeze_started', [
                'plan'  => Notifier::label('enums.' . $f->subscription->type->value),
                'gym'   => Notifier::name($f->subscription->gym),
                'until' => Notifier::date($f->ends_at),
            ], ['subject' => $f, 'collapse' => 'subscription-' . $f->subscription_id, 'data' => ['subscription_id' => $f->subscription_id]]));

        $tomorrow = $now->copy()->addDay();
        SubscriptionFreeze::with(['subscription.trainee', 'subscription.gym'])
            ->where('status', FreezeStatusEnum::ACTIVE)->where('fee_status', SubscriptionFreeze::FEE_OWED)
            ->whereBetween('ends_at', [$tomorrow->copy()->startOfDay()->utc(), $tomorrow->copy()->endOfDay()->utc()])
            ->each(fn (SubscriptionFreeze $f) => Notifier::users($f->subscription->trainee, 'freeze_ending', [
                'from' => Notifier::date($f->ends_at),
                'fee'  => (int) round((float) $f->fee),
            ], ['subject' => $f, 'collapse' => 'subscription-' . $f->subscription_id, 'data' => ['subscription_id' => $f->subscription_id]]));

        // ads whose last day is today
        MarketingAd::with('user')->where('status', MarketingAdStatusEnum::PUBLISHED)
            ->whereBetween('expires_at', [now(), $now->copy()->endOfDay()->utc()])
            ->each(fn (MarketingAd $ad) => Notifier::users($ad->user, 'ad_expiring', ['title' => $ad->title],
                \App\Services\MarketingService::authorOptions($ad)));

        // low balance, daily while still low (repeat interval: settings low_balance_repeat_hours)
        Wallet::with('user')->whereHas('user', fn ($q) => $q->whereNull('deleted_at'))
            ->each(fn (Wallet $w) => $wallets->alertIfLow($w->user));

        if ($now->isSunday()) {
            $this->plansEndingThisWeek($today);
        }

        // resold plans: the seller hasn't confirmed their money, or the gym hasn't paid it
        app(\App\Services\SellerPayoutService::class)->remind($today);

        $this->adminDigest();
    }

    private function plansEndingThisWeek(string $today): void
    {
        Subscription::where('status', SubscriptionStatusEnum::ACTIVE)
            ->whereBetween('ends_at', [now(), now()->addDays(7)])
            ->selectRaw('gym_id, COUNT(*) as total')->groupBy('gym_id')->get()
            ->each(function ($row) use ($today) {
                $gym = Gym::find($row->gym_id);
                if (! $gym) {
                    return;
                }
                $renewing = Subscription::where('gym_id', $gym->id)->where('status', SubscriptionStatusEnum::PENDING_PAYMENT)
                    ->whereNotNull('parent_id')->count();
                Notifier::gym($gym, 'plans_expiring_digest', ['count' => (int) $row->total, 'renewing' => $renewing],
                    ['subject' => $gym, 'suffix' => 'week-' . $today, 'except' => null]);
            });
    }

    /**
     * 23:00: what happened at each gym today (only gyms that had operations).
     */
    private function dailySummaries(): void
    {
        $now   = GymFacts::now();
        $start = $now->copy()->startOfDay()->utc();

        CashPayment::where('created_at', '>=', $start)
            ->selectRaw('gym_id, COUNT(*) as entries, SUM(amount_received) as cash, SUM(commission_amount) as commission')
            ->groupBy('gym_id')->get()
            ->each(function ($row) use ($now) {
                $gym = Gym::with('owner')->find($row->gym_id);
                if (! $gym || ! $gym->owner) {
                    return;
                }
                Notifier::gym($gym, 'daily_summary', [
                    'gym'        => Notifier::name($gym),
                    'entries'    => (int) $row->entries,
                    'cash'       => (int) round((float) $row->cash),
                    'commission' => (int) round((float) $row->commission),
                    'balance'    => (int) round((float) app(WalletService::class)->walletOf($gym->owner)->balance),
                ], ['subject' => $gym, 'suffix' => 'day-' . $now->toDateString(), 'except' => null]);
            });
    }

    /**
     * 08:00 e-mail to the admin team: open queue items and yesterday's numbers.
     */
    private function adminDigest(): void
    {
        $admins = User::whereNull('type')->where('is_active', true)->whereHas('roles')->whereNotNull('email')->pluck('email');
        if ($admins->isEmpty()) {
            return;
        }

        $from  = now()->subDay();
        $open  = AdminNotification::open()->whereNotNull('due_at')->selectRaw('type, COUNT(*) as total')->groupBy('type')->pluck('total', 'type');
        $lines = [
            'GODGY — daily admin digest (' . GymFacts::today() . ')',
            '',
            'Open items:',
            ...($open->isEmpty() ? ['  none'] : $open->map(fn ($n, $type) => "  $type: $n")->values()->all()),
            '',
            'Yesterday:',
            '  new trainees: ' . User::trainees()->where('created_at', '>=', $from)->count(),
            '  new gyms: ' . Gym::where('created_at', '>=', $from)->count(),
            '  bookings: ' . Booking::where('created_at', '>=', $from)->count(),
            '  top-up requests: ' . \App\Models\TopupRequest::where('created_at', '>=', $from)->count(),
        ];
        try {
            $lines[] = '';
            $lines[] = route('Admin.notifications');
        } catch (\Throwable) {
        }

        try {
            Mail::raw(implode("\n", $lines), fn ($m) => $m->to($admins->all())->subject('GODGY daily digest'));
        } catch (\Throwable $e) {
            $this->warn('Admin digest not sent: ' . $e->getMessage());
        }
    }
}
