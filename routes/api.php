<?php

use App\Http\Controllers\Api\V1;
use App\Http\Controllers\Api\V1\Owner;
use App\Http\Middleware\Idempotency;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Mobile API v1  —  implements LARAVEL_API_CONTRACT.md
|--------------------------------------------------------------------------
| Base URL: /api/v1. Paths, payloads and envelopes follow the contract; endpoints marked
| "extra" are additions required by the operating specification.
*/
Route::prefix('v1')->group(function () {

    // §4.1 Authentication (public)
    Route::prefix('auth')->controller(V1\AuthController::class)->group(function () {
        Route::middleware('throttle:auth')->group(function () {
            Route::post('/login', 'login');
            Route::post('/google', 'google');
            Route::post('/register', 'register');
            Route::post('/otp/verify', 'verifyOtp');
            Route::post('/forgot-password', 'forgotPassword');
            Route::post('/reset-password/verify', 'verifyResetCode');
            Route::post('/reset-password', 'resetPassword');
        });
        Route::post('/otp/send', 'sendOtp')->middleware('throttle:otp');
        Route::post('/logout', 'logout')->middleware('auth:sanctum');
    });

    // §4.3 Lookups (public)
    Route::get('/governorates', [V1\LookupController::class, 'governorates']);
    Route::get('/governorates/{governorate}/areas', [V1\LookupController::class, 'areas']);
    Route::get('/app-configs', [V1\LookupController::class, 'appConfigs']);

    Route::middleware(['auth:sanctum', 'throttle:api', 'user_type:trainee,owner,staff'])->group(function () {

        // §4.2 Account
        Route::get('/me', [V1\MeController::class, 'show']);
        Route::put('/me', [V1\MeController::class, 'update']);           // POST + _method=PUT for multipart
        Route::delete('/me', [V1\MeController::class, 'destroy']);
        Route::get('/me/deletion-preview', [V1\MeController::class, 'deletionPreview']);  // extra
        Route::post('/me/device-token', [V1\MeController::class, 'deviceToken']);
        Route::delete('/me/device-token', [V1\MeController::class, 'forgetDeviceToken']);   // sign-out, before /auth/logout

        // §4.4 Notifications
        Route::get('/notifications', [V1\NotificationController::class, 'index']);
        Route::get('/notifications/unread-count', [V1\NotificationController::class, 'unreadCount']);
        Route::post('/notifications/read-all', [V1\NotificationController::class, 'readAll']);
        Route::post('/notifications/{id}/read', [V1\NotificationController::class, 'read'])->whereNumber('id');

        // §4.11 / §8.10 Marketing ads (posting and delete: owner / staff, checked in the request and service)
        Route::get('/marketing/ads', [V1\MarketingController::class, 'index']);
        Route::post('/marketing/ads', [V1\MarketingController::class, 'store']);
        Route::post('/marketing/ads/{ad}/favourite', [V1\MarketingController::class, 'favourite'])->whereNumber('ad');
        Route::delete('/marketing/ads/{ad}/favourite', [V1\MarketingController::class, 'unfavourite'])->whereNumber('ad');
        Route::post('/marketing/ads/{ad}/report', [V1\MarketingController::class, 'report'])->whereNumber('ad');
        Route::delete('/marketing/ads/{ad}', [V1\MarketingController::class, 'destroy'])->whereNumber('ad');

        // Support tickets (extra)
        Route::get('/tickets', [V1\TicketController::class, 'index']);
        Route::post('/tickets', [V1\TicketController::class, 'store']);
        Route::get('/tickets/{ticket}', [V1\TicketController::class, 'show']);
        Route::post('/tickets/{ticket}/reply', [V1\TicketController::class, 'reply']);

        // §4.5 / §4.6 Discovery (owners use it to preview their gym as trainees see it)
        Route::get('/gyms', [V1\GymController::class, 'index']);
        Route::get('/gyms/{gym}', [V1\GymController::class, 'show'])->whereNumber('gym');
        Route::get('/gyms/{gym}/reviews', [V1\GymController::class, 'reviews'])->whereNumber('gym');
        Route::get('/gyms/{gym}/reviews/summary', [V1\GymController::class, 'reviewsSummary'])->whereNumber('gym');
        Route::get('/offers', [V1\GymController::class, 'offers']);
    });

    /*
    | Trainee
    */
    Route::middleware(['auth:sanctum', 'throttle:api', 'user_type:trainee'])->group(function () {
        Route::post('/gyms/{gym}/favourite', [V1\GymController::class, 'favourite'])->whereNumber('gym');
        Route::delete('/gyms/{gym}/favourite', [V1\GymController::class, 'unfavourite'])->whereNumber('gym');
        Route::get('/me/favourites', [V1\MeController::class, 'favourites']);
        Route::get('/me/reviews', [V1\BookingController::class, 'myReviews']);

        // §4.7 Negotiation, §4.8 availability and bookings
        Route::get('/gyms/{gym}/negotiation', [V1\GymController::class, 'negotiation'])->whereNumber('gym');
        Route::post('/negotiations', [V1\BookingController::class, 'negotiate']);
        Route::get('/gyms/{gym}/services/{service}/availability', [V1\GymController::class, 'availability'])->whereNumber(['gym', 'service']);
        Route::post('/bookings', [V1\BookingController::class, 'store'])->middleware(Idempotency::class);
        Route::get('/bookings', [V1\BookingController::class, 'index']);
        Route::get('/bookings/{booking}', [V1\BookingController::class, 'show'])->whereNumber('booking');
        Route::post('/bookings/{booking}/cancel', [V1\BookingController::class, 'cancel'])->whereNumber('booking');
        Route::post('/bookings/{booking}/approve-cash', [V1\BookingController::class, 'approveCash'])->whereNumber('booking')->middleware(Idempotency::class);
        Route::post('/bookings/{booking}/dispute', [V1\BookingController::class, 'dispute'])->whereNumber('booking');
        Route::post('/bookings/{booking}/review', [V1\BookingController::class, 'review'])->whereNumber('booking');

        // §4.9 Subscriptions
        Route::get('/subscriptions', [V1\SubscriptionController::class, 'index']);
        Route::get('/subscriptions/{subscription}', [V1\SubscriptionController::class, 'show'])->whereNumber('subscription');
        Route::get('/subscriptions/{subscription}/freeze-quote', [V1\SubscriptionController::class, 'freezeQuote'])->whereNumber('subscription');
        Route::post('/subscriptions/{subscription}/freeze', [V1\SubscriptionController::class, 'freeze'])->whereNumber('subscription');
        Route::post('/subscriptions/{subscription}/unfreeze', [V1\SubscriptionController::class, 'unfreeze'])->whereNumber('subscription');
        Route::post('/subscriptions/{subscription}/check-in', [V1\SubscriptionController::class, 'checkIn'])->whereNumber('subscription')->middleware('throttle:10,1');
        Route::post('/subscriptions/{subscription}/renew', [V1\SubscriptionController::class, 'renew'])->whereNumber('subscription');
        Route::post('/subscriptions/{subscription}/sell', [V1\SubscriptionController::class, 'sell'])->whereNumber('subscription');

        // §4.10 Resale market
        Route::get('/market/listings', [V1\MarketController::class, 'index']);
        Route::get('/market/listings/{listing}', [V1\MarketController::class, 'show'])->whereNumber('listing');
        Route::delete('/market/listings/{listing}', [V1\MarketController::class, 'destroy'])->whereNumber('listing');
        Route::post('/market/listings/{listing}/trial', [V1\MarketController::class, 'trial'])->whereNumber('listing');
        Route::post('/market/listings/{listing}/negotiate', [V1\MarketController::class, 'negotiate'])->whereNumber('listing');
        Route::post('/market/listings/{listing}/payout/confirm', [V1\MarketController::class, 'confirmPayout'])->whereNumber('listing');
        Route::post('/market/listings/{listing}/payout/report', [V1\MarketController::class, 'reportPayout'])->whereNumber('listing');
    });

    /*
    | Owner & staff (§6 - §8). Trainees get 403 "This is for gym owners and their staff."
    */
    Route::prefix('owner')->middleware(['auth:sanctum', 'throttle:api', 'user_type:owner,staff'])->group(function () {
        // §8.2 / §8.3 Dashboard and pending requests
        Route::get('/dashboard', [Owner\DashboardController::class, 'dashboard']);
        Route::get('/requests', [Owner\DashboardController::class, 'requests']);
        Route::get('/requests/{id}', [Owner\DashboardController::class, 'show'])->whereNumber('id');
        Route::post('/requests/{id}/confirm', [Owner\DashboardController::class, 'confirm'])->whereNumber('id');
        Route::post('/requests/{id}/reject', [Owner\DashboardController::class, 'reject'])->whereNumber('id');
        Route::post('/requests/{id}/advance', [Owner\DashboardController::class, 'advance'])->whereNumber('id');
        Route::get('/bookings', [Owner\DashboardController::class, 'bookings']);
        Route::get('/payouts', [Owner\DashboardController::class, 'payouts']);
        Route::post('/trainees/{trainee}/block', [Owner\DashboardController::class, 'block'])->whereNumber('trainee');

        // §8.4 Reception
        Route::post('/reception/check', [Owner\ReceptionController::class, 'check']);
        Route::post('/reception/{booking}/confirm', [Owner\ReceptionController::class, 'confirm'])->whereNumber('booking');
        Route::get('/reception/{booking}/operation', [Owner\ReceptionController::class, 'operation'])->whereNumber('booking');
        Route::post('/reception/{booking}/rating', [Owner\ReceptionController::class, 'rating'])->whereNumber('booking');

        // §8.1 Onboarding and gym management
        Route::get('/gyms', [Owner\GymController::class, 'index']);
        Route::get('/service-templates', [Owner\GymController::class, 'templates']);
        Route::post('/gyms', [Owner\GymController::class, 'store'])->middleware('user_type:owner');
        Route::get('/gyms/{gym}', [Owner\GymController::class, 'show']);
        Route::put('/gyms/{gym}', [Owner\GymController::class, 'update']);
        Route::post('/gyms/{gym}/photos', [Owner\GymController::class, 'addPhotos']);
        Route::delete('/gyms/{gym}/photos/{photo}', [Owner\GymController::class, 'removePhoto'])->whereNumber('photo');
        Route::post('/gyms/{gym}/submit', [Owner\GymController::class, 'submit']);

        // §8.6 Switches
        Route::get('/gyms/{gym}/switches', [Owner\GymController::class, 'switches']);
        Route::patch('/gyms/{gym}/status', [Owner\GymController::class, 'status']);
        Route::patch('/gyms/{gym}/switches/{key}', [Owner\GymController::class, 'setSwitch']);

        // §8.7 Branches, staff and role permissions (owner only)
        Route::get('/gyms/{gym}/branches', [Owner\GymController::class, 'branches']);
        Route::post('/gyms/{gym}/branches', [Owner\GymController::class, 'storeBranch']);
        Route::get('/gyms/{gym}/staff', [Owner\StaffController::class, 'index']);
        Route::post('/gyms/{gym}/staff', [Owner\StaffController::class, 'store']);
        Route::put('/staff/{staff}/permissions', [Owner\StaffController::class, 'permissions']);
        Route::delete('/staff/{staff}', [Owner\StaffController::class, 'destroy']);
        Route::get('/gyms/{gym}/roles/{role}/permissions', [Owner\StaffController::class, 'rolePermissions']);
        Route::put('/gyms/{gym}/roles/{role}/permissions', [Owner\StaffController::class, 'updateRolePermissions']);

        // §8.5 Services, pricing and negotiation
        Route::get('/gyms/{gym}/services', [Owner\CatalogController::class, 'services']);
        Route::post('/gyms/{gym}/services', [Owner\CatalogController::class, 'storeService']);
        Route::put('/services/{service}', [Owner\CatalogController::class, 'updateService']);
        Route::patch('/services/{service}/status', [Owner\CatalogController::class, 'status']);
        Route::put('/gyms/{gym}/negotiation', [Owner\CatalogController::class, 'negotiation']);
        Route::get('/gyms/{gym}/negotiation/stats', [Owner\CatalogController::class, 'negotiationStats']);

        // §8.9 Today's offers (one offer per service)
        Route::get('/gyms/{gym}/offers', [Owner\CatalogController::class, 'offers']);
        Route::post('/gyms/{gym}/offers', [Owner\CatalogController::class, 'storeOffer']);
        Route::patch('/offers/{offer}', [Owner\CatalogController::class, 'updateOffer'])->whereNumber('offer');
        Route::delete('/offers/{offer}', [Owner\CatalogController::class, 'destroyOffer'])->whereNumber('offer');
        Route::get('/gyms/{gym}/listing', [Owner\GymController::class, 'listing']);

        // §8.11 Reviews
        Route::get('/gyms/{gym}/reviews/summary', [Owner\GymController::class, 'reviewsSummary']);
        Route::get('/gyms/{gym}/reviews', [Owner\GymController::class, 'reviews']);

        // §8.8 Wallet
        Route::get('/wallet', [Owner\WalletController::class, 'show']);
        Route::get('/packages', [Owner\WalletController::class, 'packages']);
        Route::get('/top-ups', [Owner\WalletController::class, 'topups']);
        Route::post('/top-ups', [Owner\WalletController::class, 'storeTopup']);
        Route::get('/ledger', [Owner\WalletController::class, 'ledger']);
        Route::get('/ledger/export', [Owner\WalletController::class, 'export']);
    });
});
