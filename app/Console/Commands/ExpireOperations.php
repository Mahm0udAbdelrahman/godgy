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
            ->whereNull('subscription_id')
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

        // Reminders (plan ending, low balance…) are sent by app:notification-reminders

        $this->info("Expired: {$bookings} bookings, {$subscriptions} subscriptions, {$freezes} freezes.");

        return self::SUCCESS;
    }
}
