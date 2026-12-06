<?php

namespace App\Providers;

use App\Models;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // One Firebase client per process (a queue worker reuses it for every push)
        $this->app->singleton(\App\Helpers\SendNotificationHelper::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Short, stable names stored in polymorphic columns instead of class names
        Relation::enforceMorphMap([
            'user'                => Models\User::class,
            'gym'                 => Models\Gym::class,
            'gym_service'         => Models\GymService::class,
            'gym_offer'           => Models\GymOffer::class,
            'booking'             => Models\Booking::class,
            'gym_membership'      => Models\GymMembership::class,
            'subscription'        => Models\Subscription::class,
            'subscription_freeze' => Models\SubscriptionFreeze::class,
            'subscription_sale'   => Models\SubscriptionSale::class,
            'cash_payment'        => Models\CashPayment::class,
            'topup_request'       => Models\TopupRequest::class,
            'marketing_ad'        => Models\MarketingAd::class,
            'wallet'              => Models\Wallet::class,
            'service'             => Models\Service::class,
            'setting'             => Models\Setting::class,
            'support_ticket'      => Models\SupportTicket::class,
            'topup_package'       => Models\TopupPackage::class,
            'city'                => Models\City::class,
            'country'             => Models\Country::class,
            'region'              => Models\Region::class,
            'gym_branch'          => Models\GymBranch::class,
            'gym_staff'           => Models\GymStaff::class,
            'gym_equipment'       => Models\GymEquipment::class,
            'gym_image'           => Models\GymImage::class,
            'gym_closure'         => Models\GymClosure::class,
            'price_tier'          => Models\PriceTier::class,
            'negotiation_offer'   => Models\NegotiationOffer::class,
            'check_in'            => Models\CheckIn::class,
            'rating'              => Models\Rating::class,
            'report'              => Models\Report::class,
            'favorite'            => Models\Favorite::class,
            'ticket_message'      => Models\TicketMessage::class,
            'send_notification'   => Models\SendNotification::class,
            'equipment_template'  => Models\EquipmentTemplate::class,
            'wallet_transaction'  => Models\WalletTransaction::class,
            'platform_transaction'=> Models\PlatformTransaction::class,
            'audit_log'           => Models\AuditLog::class,
            'gym_request'         => Models\GymRequest::class,
            'resale_trial'        => Models\ResaleTrial::class,
            'role'                => \Spatie\Permission\Models\Role::class,
            'permission'          => \Spatie\Permission\Models\Permission::class,
        ]);

        // Numeric notification ids: MySQL fills `number` itself (auto-increment); other drivers here
        if (\Illuminate\Support\Facades\DB::connection()->getDriverName() !== 'mysql') {
            \Illuminate\Notifications\DatabaseNotification::creating(function ($n) {
                $n->number ??= (int) \Illuminate\Notifications\DatabaseNotification::max('number') + 1;
            });
        }

        // Sidebar badge counts for the GODGY admin layout
        View::composer('dashboard.layouts.*', \App\Http\View\Composers\AdminCountsComposer::class);

        // Protect OTP / login endpoints from brute force and SMS flooding
        RateLimiter::for('otp', fn (Request $request) => [
            Limit::perMinute(3)->by('otp:' . $request->input('phone', $request->ip())),
            Limit::perHour(10)->by('otp-ip:' . $request->ip()),
        ]);

        RateLimiter::for('auth', fn (Request $request) => Limit::perMinute(10)->by('auth:' . $request->ip()));

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)->by($request->user()?->id ?: $request->ip()));
    }
}
