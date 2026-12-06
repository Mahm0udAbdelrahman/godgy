<?php

namespace App\Console\Commands;

use App\Enums\BookingStatusEnum;
use App\Enums\FreezeStatusEnum;
use App\Enums\GymRequestStatusEnum;
use App\Enums\GymRequestTypeEnum;
use App\Enums\SubscriptionStatusEnum;
use App\Models\Booking;
use App\Models\GymRequest;
use App\Models\Subscription;
use App\Models\SubscriptionFreeze;
use App\Models\Wallet;
use App\Services\Notifier;
use App\Services\WalletService;
use Illuminate\Console\Command;

/**
 * Daily housekeeping: expire past bookings, finished subscriptions and freezes,
 * remind trainees before their subscription ends, and repeat low-balance alerts.
 */
class ExpireOperations extends Command
{
    protected $signature = 'app:expire-operations';

    protected $description = 'Expire past bookings, subscriptions and freezes; send reminders';

    public function handle(WalletService $wallets): int
    {
        $bookings = Booking::where('status', BookingStatusEnum::BOOKED)
            ->whereDate('booking_date', '<', today())
            ->update(['status' => BookingStatusEnum::EXPIRED]);

        // Their rows leave the owner's Orders tab
        GymRequest::pending()->where('type', GymRequestTypeEnum::BOOKING)
            ->whereHasMorph('requestable', [Booking::class], fn ($q) => $q->where('status', BookingStatusEnum::EXPIRED))
            ->update(['status' => GymRequestStatusEnum::REJECTED, 'handled_at' => now()]);

        $freezes = SubscriptionFreeze::where('status', FreezeStatusEnum::ACTIVE)
            ->where('ends_at', '<=', now())
            ->update(['status' => FreezeStatusEnum::COMPLETED]);

        // Unpaid freeze requests whose start passed more than a day ago are dropped
        SubscriptionFreeze::where('status', FreezeStatusEnum::PENDING_PAYMENT)
            ->where('starts_at', '<', now()->subDay())
            ->update(['status' => FreezeStatusEnum::CANCELLED]);

        // Gyms that are closed right now keep subscriptions alive (they get extended on re-opening)
        $subscriptions = Subscription::where('status', SubscriptionStatusEnum::ACTIVE)
            ->where('ends_at', '<=', now())
            ->whereHas('gym', fn ($q) => $q->where('is_open', true))
            ->update(['status' => SubscriptionStatusEnum::EXPIRED]);

        Subscription::with(['trainee', 'gym'])
            ->where('status', SubscriptionStatusEnum::ACTIVE)
            ->whereBetween('ends_at', [now()->addDays(3)->startOfDay(), now()->addDays(3)->endOfDay()])
            ->each(fn (Subscription $s) => Notifier::send($s->trainee, 'subscription_expiring', [
                'gym' => $s->gym->translated('name'), 'days' => 3,
            ], ['subscription_id' => $s->id]));

        Wallet::with('user')->whereHas('user', fn ($q) => $q->whereNull('deleted_at'))
            ->each(fn (Wallet $w) => $wallets->alertIfLow($w->user));

        $this->info("Expired: {$bookings} bookings, {$subscriptions} subscriptions, {$freezes} freezes.");

        return self::SUCCESS;
    }
}
