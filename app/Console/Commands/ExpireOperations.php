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
use Illuminate\Console\Command;

/**
 * Daily housekeeping: expire past bookings, finished subscriptions and freezes,
 * and drop unpaid freeze requests.
 */
class ExpireOperations extends Command
{
    protected $signature = 'app:expire-operations';

    protected $description = 'Expire past bookings, subscriptions and freezes';

    public function handle(): int
    {
        // A plan's purchase waits for reception (or the trainee cancels it): only visits expire
        $bookings = Booking::where('status', BookingStatusEnum::BOOKED)
            ->whereNull('subscription_id')->whereNull('subscription_sale_id')->whereNull('resale_trial_id')
            ->whereDate('booking_date', '<', today())
            ->update(['status' => BookingStatusEnum::EXPIRED]);

        // Their rows leave the owner's Orders tab
        GymRequest::pending()->where('type', GymRequestTypeEnum::BOOKING)
            ->whereHasMorph('requestable', [Booking::class], fn ($q) => $q->where('status', BookingStatusEnum::EXPIRED))
            ->update(['status' => GymRequestStatusEnum::REJECTED, 'handled_at' => now()]);

        // A freeze paid up front (before 2026-12) just ends; one whose fee is owed waits for the
        // gym to confirm the unfreeze (no entry, no check-in until then)
        $freezes = SubscriptionFreeze::where('status', FreezeStatusEnum::ACTIVE)
            ->where('ends_at', '<=', now())->where('fee_status', SubscriptionFreeze::FEE_PAID)
            ->update(['status' => FreezeStatusEnum::COMPLETED]);
        $awaiting = SubscriptionFreeze::with(['subscription.trainee', 'subscription.gym'])->where('status', FreezeStatusEnum::ACTIVE)
            ->where('ends_at', '<=', now())->where('fee_status', SubscriptionFreeze::FEE_OWED)->get();
        foreach ($awaiting as $freeze) {
            $freeze->update(['status' => FreezeStatusEnum::AWAITING_UNFREEZE]);
            \App\Services\Notifier::users($freeze->subscription->trainee, 'freeze_awaiting_unfreeze', [
                'gym' => \App\Services\Notifier::name($freeze->subscription->gym),
                'fee' => (int) round((float) $freeze->fee),
            ], ['subject' => $freeze, 'collapse' => 'subscription-' . $freeze->subscription_id,
                'data' => ['subscription_id' => $freeze->subscription_id]]);
        }

        // Unpaid freeze requests whose start passed more than a day ago are dropped
        SubscriptionFreeze::where('status', FreezeStatusEnum::PENDING_PAYMENT)
            ->where('starts_at', '<', now()->subDay())
            ->update(['status' => FreezeStatusEnum::CANCELLED]);

        // Gyms that are closed right now keep subscriptions alive (they get extended on re-opening)
        $subscriptions = Subscription::where('status', SubscriptionStatusEnum::ACTIVE)
            ->where('ends_at', '<=', now())
            ->whereHas('gym', fn ($q) => $q->where('is_open', true))
            ->update(['status' => SubscriptionStatusEnum::EXPIRED]);

        // Reminders (plan ending, low balance…) are sent by app:notification-reminders

        $this->info("Expired: {$bookings} bookings, {$subscriptions} subscriptions, {$freezes} freezes; {$awaiting->count()} freezes wait for the gym.");

        return self::SUCCESS;
    }
}
