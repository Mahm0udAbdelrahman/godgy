<?php

namespace App\Services\Api;

use App\Enums\BookingStatusEnum;
use App\Enums\GymStatusEnum;
use App\Enums\PlatformTransactionTypeEnum;
use App\Enums\SubscriptionSaleStatusEnum;
use App\Enums\SubscriptionStatusEnum;
use App\Enums\WalletTransactionTypeEnum;
use App\Models\Booking;
use App\Models\PlatformTransaction;
use App\Models\Subscription;
use App\Models\SubscriptionSale;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Notifier;
use App\Services\WalletService;
use Illuminate\Support\Facades\DB;

/**
 * Self-service account deletion. The user first sees what will be lost
 * (subscriptions, bookings and, for gym owners, the remaining package balance
 * which goes to the platform account) and must explicitly confirm.
 */
class AccountService
{
    public function __construct(private WalletService $wallet) {}

    public function preview(User $user): array
    {
        if ($user->isGymOwner()) {
            $gymIds = $user->ownedGyms()->pluck('id');

            return [
                'type'                   => 'gym',
                'wallet_balance'         => (float) $this->wallet->walletOf($user)->balance,
                'balance_goes_to_app'    => true,
                'gyms'                   => $user->ownedGyms()->get(['id', 'name_ar', 'name_en']),
                'running_subscriptions'  => Subscription::whereIn('gym_id', $gymIds)->running()->count(),
                'upcoming_bookings'      => Booking::whereIn('gym_id', $gymIds)->upcoming()->count(),
                'warning'                => __('Your remaining package balance will be transferred to the app account and cannot be refunded.'),
            ];
        }

        return [
            'type'                  => 'trainee',
            'running_subscriptions' => $user->subscriptions()->running()->with('gym:id,name_ar,name_en')->get(),
            'upcoming_bookings'     => $user->bookings()->upcoming()->with('gym:id,name_ar,name_en')->get(),
            'warning'               => __('Your subscriptions and bookings will be lost and cannot be restored.'),
        ];
    }

    public function delete(User $user): void
    {
        DB::transaction(function () use ($user) {
            if ($user->isGymOwner()) {
                $this->closeOwner($user);
            } else {
                $this->closeTrainee($user);
            }

            AuditLogger::log('account_deleted', $user, ['email' => $user->email]);

            $user->tokens()->delete();
            $user->deviceTokens()->delete();
            // Free the unique email / phone so they can be used again
            $user->update([
                'email'     => "deleted_{$user->id}_" . $user->email,
                'phone'     => null,
                'google_id' => null,
                'firebase_uid' => null,
                'fcm_token' => null,
                'is_active' => false,
            ]);
            $user->delete();
        });
    }

    /**
     * Plan holders hear the gym left GODGY; the admins get the balance, plans and bookings to settle.
     */
    private function notifyOwnerLeft(User $owner, float $balance): void
    {
        $gyms     = $owner->ownedGyms()->get();
        $gymIds   = $gyms->pluck('id');
        $plans    = Subscription::whereIn('gym_id', $gymIds)->running()->with('gym')->get();
        $bookings = Booking::whereIn('gym_id', $gymIds)->where('status', BookingStatusEnum::BOOKED)->count();

        foreach ($plans as $plan) {
            Notifier::users($plan->trainee, 'gym_left', ['gym' => Notifier::name($plan->gym)],
                ['subject' => $plan, 'except' => null, 'data' => ['subscription_id' => $plan->id]]);
        }

        if ($balance > 0 || $plans->isNotEmpty() || $bookings > 0 || \App\Models\TopupRequest::where('user_id', $owner->id)->where('status', \App\Enums\TopupStatusEnum::PENDING)->exists()) {
            Notifier::admins('account_deleted', [
                'owner'    => (string) $owner->name,
                'gym'      => $gyms->isEmpty() ? '—' : [
                    'ar' => $gyms->map(fn ($g) => Notifier::name($g)['ar'])->implode('، '),
                    'en' => $gyms->map(fn ($g) => Notifier::name($g)['en'])->implode(', '),
                ],
                'balance'  => (int) round($balance),
                'plans'    => $plans->count(),
                'bookings' => $bookings,
            ], ['subject' => $owner, 'route_params' => [], 'data' => ['user_id' => $owner->id]]);
        }
    }

    private function closeTrainee(User $user): void
    {
        $user->bookings()->where('status', BookingStatusEnum::BOOKED)
            ->update(['status' => BookingStatusEnum::CANCELLED, 'cancelled_at' => now()]);

        $user->subscriptions()->where('status', SubscriptionStatusEnum::PENDING_PAYMENT)
            ->update(['status' => SubscriptionStatusEnum::CANCELLED]);

        SubscriptionSale::where('seller_id', $user->id)
            ->whereIn('status', [SubscriptionSaleStatusEnum::LISTED, SubscriptionSaleStatusEnum::RESERVED])
            ->update(['status' => SubscriptionSaleStatusEnum::CANCELLED]);
    }

    private function closeOwner(User $user): void
    {
        $balance = (float) $this->wallet->walletOf($user)->balance;
        $this->notifyOwnerLeft($user, $balance);

        if ($balance > 0) {
            $tx = $this->wallet->debit($user, $balance, WalletTransactionTypeEnum::ACCOUNT_DELETION, null, 'Owner account deleted, balance moved to the app account');

            PlatformTransaction::create([
                'type'           => PlatformTransactionTypeEnum::ACCOUNT_DELETION,
                'amount'         => $balance,
                'user_id'        => $user->id,
                'reference_type' => $tx->getMorphClass(),
                'reference_id'   => $tx->id,
                'description'    => 'Remaining package balance of a deleted gym owner',
            ]);
        }

        foreach ($user->ownedGyms as $gym) {
            $bookings = $gym->bookings()->where('status', BookingStatusEnum::BOOKED)->with('trainee')->get();
            foreach ($bookings as $booking) {
                $booking->update(['status' => BookingStatusEnum::CANCELLED, 'cancelled_at' => now()]);
                Notifier::users($booking->trainee, 'booking_cancelled_gym_left', ['gym' => Notifier::name($gym)],
                    ['subject' => $booking, 'except' => null, 'data' => ['booking_id' => $booking->id]]);
            }

            $gym->update(['status' => GymStatusEnum::SUSPENDED, 'is_open' => false]);
            $gym->staff()->update(['is_active' => false]);
        }
    }
}
