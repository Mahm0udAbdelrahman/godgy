<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Dashboard\AuthController;
use App\Http\Controllers\Dashboard\GymController;
use App\Http\Controllers\Dashboard\HomeController;
use App\Http\Controllers\Dashboard\RoleController;
use App\Http\Controllers\Dashboard\UserController;
use App\Http\Controllers\Dashboard\NotificationController;
use Mcamara\LaravelLocalization\Facades\LaravelLocalization;
use App\Http\Controllers\Dashboard\SendNotificationController;
use App\Http\Controllers\Dashboard\TraineeController;
use App\Http\Controllers\Dashboard\AuditLogController;
use App\Http\Controllers\Dashboard\BookingController;
use App\Http\Controllers\Dashboard\FinanceController;
use App\Http\Controllers\Dashboard\GymReviewController;
use App\Http\Controllers\Dashboard\LocationController;
use App\Http\Controllers\Dashboard\MarketingAdController;
use App\Http\Controllers\Dashboard\ServiceController;
use App\Http\Controllers\Dashboard\SettingController;
use App\Http\Controllers\Dashboard\SwitchController;
use App\Http\Controllers\Dashboard\TicketController;
use App\Http\Controllers\Dashboard\TopupController;
use App\Http\Controllers\Dashboard\TopupPackageController;

Route::group(
    [
        'prefix'     => LaravelLocalization::setLocale(),
        'middleware' => ['localeSessionRedirect', 'localizationRedirect', 'localeViewPath'],
    ], function () {

        Route::get('/admin/login', [AuthController::class, 'login'])->name('login');
        Route::post('/admin/login', [AuthController::class, 'loginAction'])->name('loginAction');

        Route::group(['middleware' => ['auth', 'notification', 'is_role'], 'prefix' => 'admin', 'as' => 'Admin.'], function () {
            // home
            Route::get('/home', [HomeController::class, 'index'])->name('home');

            // roles
            Route::resource('roles', RoleController::class);

            // users
            Route::resource('users', UserController::class);
            Route::resource('trainees', TraineeController::class);
            Route::resource('gyms', GymController::class);
            Route::post('/users/bulk-delete', [UserController::class, 'bulkDelete'])
                ->name('users.bulkDelete');

            Route::post('/trainees/bulk-delete', [TraineeController::class, 'bulkDelete'])
                ->name('trainees.bulkDelete');

            Route::post('/gyms/bulk-delete', [GymController::class, 'bulkDelete'])
                ->name('gyms.bulkDelete');
            Route::get('/gyms/{owner}/add-gym', [GymController::class, 'addGym'])
                ->name('gyms.addGym')->middleware('permission:gyms-create');
            Route::post('/gyms/{owner}/add-gym', [GymController::class, 'storeGym'])
                ->name('gyms.storeGym')->middleware('permission:gyms-create');



            Route::get('/profile', [UserController::class, 'profile'])->name('profile');
            Route::put('/profile', [UserController::class, 'updateProfile'])->name('updateProfile');

            // notifications
            // admin work queue (docs/NOTIFICATIONS_SYSTEM.md §9)
            Route::get('/notifications', [NotificationController::class, 'getNotifications'])->name('notifications');
            Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount'])->name('notifications.unreadCount');
            Route::get('/notifications/read-all', [NotificationController::class, 'ReadAll'])->name('notifications.markAllRead');
            Route::post('/notifications/read-all', [NotificationController::class, 'ReadAll']);
            Route::post('/notifications/read', [NotificationController::class, 'markAsRead'])->name('notifications.markAsRead');
            Route::get('/notifications/{notification}/open', [NotificationController::class, 'open'])->name('notifications.open')->whereNumber('notification');
            Route::post('/notifications/{notification}/read', [NotificationController::class, 'markAsRead'])->name('notifications.read')->whereNumber('notification');
            Route::post('/notifications/{notification}/handle', [NotificationController::class, 'handle'])->name('notifications.handle')->whereNumber('notification');

            // send_notifications
            Route::get('send_notifications', [SendNotificationController::class, 'index'])->name('send_notifications.index');
            Route::get('send_notifications/create', [SendNotificationController::class, 'create'])->name('send_notifications.create');
            Route::post('send_notifications', [SendNotificationController::class, 'store'])->name('send_notifications.store');
            Route::delete('send_notifications/{id}', [SendNotificationController::class, 'destroy'])->name('send_notifications.destroy');
            // gym review & approval
            Route::get('gym-requests', [GymReviewController::class, 'index'])->name('gym_requests.index');
            Route::get('gym-requests/{gym}', [GymReviewController::class, 'show'])->name('gym_requests.show');
            Route::post('gym-requests/{gym}/approve', [GymReviewController::class, 'approve'])->name('gym_requests.approve');
            Route::post('gym-requests/{gym}/reject', [GymReviewController::class, 'reject'])->name('gym_requests.reject');
            Route::post('gym-requests/{gym}/toggle', [GymReviewController::class, 'toggle'])->name('gym_requests.toggle');

            // package top-ups
            // Bookings across all gyms
            Route::get('bookings', [BookingController::class, 'index'])->name('bookings.index');
            Route::get('bookings/{booking}', [BookingController::class, 'show'])->name('bookings.show')->whereNumber('booking');
            Route::post('bookings/{booking}/dispute', [BookingController::class, 'settleDispute'])->name('bookings.dispute')->whereNumber('booking');
            // Plans: subscriptions, freezes, resales (read-only, except settling a seller's payout)
            Route::get('plans/subscriptions', [\App\Http\Controllers\Dashboard\PlanController::class, 'subscriptions'])->name('plans.subscriptions');
            Route::get('plans/freezes', [\App\Http\Controllers\Dashboard\PlanController::class, 'freezes'])->name('plans.freezes');
            Route::get('plans/resales', [\App\Http\Controllers\Dashboard\PlanController::class, 'resales'])->name('plans.resales');
            Route::post('plans/resales/{sale}/payout', [\App\Http\Controllers\Dashboard\PlanController::class, 'settlePayout'])->name('plans.resales.payout')->whereNumber('sale');

            Route::get('topups', [TopupController::class, 'index'])->name('topups.index');
            Route::post('topups/{topup}/approve', [TopupController::class, 'approve'])->name('topups.approve');
            Route::post('topups/{topup}/reject', [TopupController::class, 'reject'])->name('topups.reject');
            Route::resource('topup-packages', TopupPackageController::class)->only(['index', 'store', 'update', 'destroy'])
                ->names('topup_packages')->parameters(['topup-packages' => 'topupPackage']);

            // service catalog & commissions
            Route::resource('services', ServiceController::class)->only(['index', 'store', 'update']);
            Route::post('services/{service}/toggle', [ServiceController::class, 'toggle'])->name('services.toggle');

            // settings
            Route::get('settings', [SettingController::class, 'index'])->name('settings.index');
            Route::put('settings', [SettingController::class, 'update'])->name('settings.update');
            Route::get('settings/commissions', [SettingController::class, 'commissions'])->name('settings.commissions');
            Route::put('settings/commissions', [SettingController::class, 'updateCommissions'])->name('settings.commissions.update');

            // switches: service visibility, feature switches, governorates (JSON)
            Route::get('switches', [SwitchController::class, 'index'])->name('switches.index');
            Route::patch('switches/services/{service}', [SwitchController::class, 'service'])->name('switches.services.update');
            Route::patch('switches/features/{key}', [SwitchController::class, 'feature'])
                ->whereIn('key', array_keys(SwitchController::FEATURES))->name('switches.features.update');
            Route::patch('switches/governorates/{city}', [SwitchController::class, 'governorate'])->name('switches.governorates.update');

            // countries / governorates / regions
            Route::get('locations', [LocationController::class, 'index'])->name('locations.index');
            Route::post('locations', [LocationController::class, 'store'])->name('locations.store');
            Route::post('locations/{kind}/{id}/toggle', [LocationController::class, 'toggle'])->name('locations.toggle');

            // finance
            Route::get('finance/wallets', [FinanceController::class, 'wallets'])->name('finance.wallets');
            Route::get('finance/wallets/{wallet}', [FinanceController::class, 'transactions'])->name('finance.transactions');
            Route::get('finance/revenue', [FinanceController::class, 'revenue'])->name('finance.revenue');

            // support tickets
            Route::get('tickets', [TicketController::class, 'index'])->name('tickets.index');
            Route::get('tickets/{ticket}', [TicketController::class, 'show'])->name('tickets.show');
            Route::post('tickets/{ticket}/reply', [TicketController::class, 'reply'])->name('tickets.reply');
            Route::delete('tickets/{ticket}', [TicketController::class, 'destroy'])->name('tickets.destroy');

            // marketing ads & reports
            Route::get('marketing-ads', [MarketingAdController::class, 'index'])->name('marketing_ads.index');
            Route::post('marketing-ads/{marketingAd}/publish', [MarketingAdController::class, 'publish'])->name('marketing_ads.publish');
            Route::post('marketing-ads/{marketingAd}/reject', [MarketingAdController::class, 'reject'])->name('marketing_ads.reject');
            Route::post('offers/{gymOffer}/publish', [MarketingAdController::class, 'publishOffer'])->name('offers.publish');
            Route::post('offers/{gymOffer}/reject', [MarketingAdController::class, 'rejectOffer'])->name('offers.reject');
            Route::post('reports/{report}/close', [MarketingAdController::class, 'closeReport'])->name('reports.close')->middleware('permission:marketing_ads-update');

            // audit log
            Route::get('audit-logs', [AuditLogController::class, 'index'])->name('audit_logs.index');

            // logout
            Route::post('logout', [AuthController::class, 'logout'])->name('logout');

        });
    });
Route::get('/notifications/count', function () {
    return response()->json([
        'unread_count' => \App\Http\Controllers\Dashboard\NotificationController::unreadFor(auth()->user()),
    ]);
})->middleware(['auth', 'is_role'])->name('notifications.count');
