<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withBroadcasting(__DIR__.'/../routes/channels.php', ['middleware' => ['web', 'auth']])
    ->withMiddleware(function (Middleware $middleware): void {
         $middleware->alias([
            /**** OTHER MIDDLEWARE ALIASES ****/
            'is_role'             => \App\Http\Middleware\AdminMiddleware::class,
            'notification'        => \App\Http\Middleware\CheckNotification::class,
            'lang' =>                 \App\Http\Middleware\SetLocaleFromHeader::class,
            'localize'                => \Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRoutes::class,
            'localizationRedirect'    => \Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter::class,
            'localeSessionRedirect'   => \Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect::class,
            'localeCookieRedirect'    => \Mcamara\LaravelLocalization\Middleware\LocaleCookieRedirect::class,
            'localeViewPath'          => \Mcamara\LaravelLocalization\Middleware\LaravelLocalizationViewPath::class,
            'permission'              => \Spatie\Permission\Middleware\PermissionMiddleware::class,
            'role'                    => \Spatie\Permission\Middleware\RoleMiddleware::class,
            'user_type'               => \App\Http\Middleware\EnsureUserType::class,
        ]);
        // Every API response follows the Accept-Language header (ar / en)
        $middleware->api(append: [\App\Http\Middleware\SetLocaleFromHeader::class]);
        // Guests on the dashboard go to the admin sign-in page in the language of the URL
        // (/en/admin/home → /en/admin/login). There is no plain /login page.
        $middleware->redirectGuestsTo(
            fn (Request $request) =>
                $request->is('api/*') ? null : \Mcamara\LaravelLocalization\Facades\LaravelLocalization::localizeUrl('/admin/login')
        );
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Business rule violations are expected user errors, not application errors
        $exceptions->dontReport([\App\Exceptions\BusinessException::class]);
        // Route-model 404s carry the contract's per-resource messages ("Gym not found.", ...)
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }
            $previous = $e->getPrevious();
            $model    = $previous instanceof \Illuminate\Database\Eloquent\ModelNotFoundException ? class_basename($previous->getModel()) : null;
            $message  = match ($model) {
                'Gym'                => __('Gym not found.'),
                'Booking'            => __('Booking not found.'),
                'Subscription'       => __('Plan not found.'),
                'SubscriptionSale'   => __('Listing not found.'),
                'MarketingAd'        => __('Ad not found.'),
                'GymService'         => __('Service not found.'),
                'GymStaff'           => __('Staff member not found.'),
                'GymRequest'         => __('This request was already handled.'),
                'GymOffer'           => __('Offer not found.'),
                'City'               => __('Governorate not found.'),
                null                 => $e->getMessage() ?: __('Not found'),
                default              => __('Not found'),
            };

            return response()->json(['message' => $message], 404);
        });
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request, \Throwable $e) =>
                $request->is('api/*') || $request->expectsJson()
        );
})->create();
