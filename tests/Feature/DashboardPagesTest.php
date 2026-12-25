<?php

namespace Tests\Feature;

use App\Enums\UserTypeEnum;
use App\Models\User;
use Database\Seeders\AdminSeeder;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\DemoSeeder;
use Database\Seeders\LocationSeeder;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Every admin dashboard page renders for the admin and is refused for app users.
 */
class DashboardPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_pages_render(): void
    {
        $this->seed([PermissionSeeder::class, AdminSeeder::class, LocationSeeder::class, CatalogSeeder::class, DemoSeeder::class]);
        $admin = User::where('email', env('ADMIN_EMAIL', 'admin@admin.com'))->first();
        $gymId = \App\Models\Gym::value('id');
        $walletId = \App\Models\Wallet::value('id');

        // a transfer-paid offer waiting on the Marketing page
        $pending = \App\Models\Gym::find($gymId)->offers()->create([
            'title' => 'Day pass', 'price' => 40, 'reach' => 'governorate', 'duration_days' => 1, 'publishing_fee' => 25,
            'is_active' => false, 'status' => 'pending', 'payment_method' => 'vodafone_cash', 'transfer_reference' => '0114', 'batch' => (string) \Illuminate\Support\Str::uuid(),
        ]);

        $pages = [
            '/admin/home', '/admin/gym-requests', "/admin/gym-requests/{$gymId}", '/admin/topups', '/admin/topup-packages',
            '/admin/services', '/admin/settings', '/admin/locations', '/admin/finance/wallets', "/admin/finance/wallets/{$walletId}",
            '/admin/finance/revenue', '/admin/tickets', '/admin/marketing-ads', '/admin/audit-logs', '/admin/send_notifications',
            '/admin/send_notifications/create', '/admin/notifications', '/admin/users', '/admin/trainees', '/admin/gyms', '/admin/roles',
            '/admin/settings/commissions', '/admin/switches', '/admin/bookings', "/admin/gym-requests?status=approved&gym={$gymId}",
            '/admin/topups?status=approved', '/admin/tickets?status=closed', '/admin/gym-requests?search=a', '/admin/profile',
            '/admin/plans/subscriptions', '/admin/plans/freezes', '/admin/plans/resales',
            '/admin/plans/subscriptions?status=active&q=a', '/admin/plans/freezes?fee_status=owed', '/admin/plans/resales?status=listed',
        ];

        // Routes are registered without the locale prefix in tests (it is resolved from the URL at boot)
        $this->withoutMiddleware([
            \Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect::class,
            \Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter::class,
        ]);

        foreach ($pages as $page) {
            $status = $this->actingAs($admin)->get($page)->status();
            $this->assertSame(200, $status, "{$page} returned {$status}");
        }

        $this->actingAs($admin)->get('/admin/marketing-ads')->assertSee('0114');
        $this->actingAs($admin)->post("/admin/offers/{$pending->id}/publish")->assertRedirect();
        $this->assertSame('published', $pending->fresh()->status);

        $trainee = User::where('type', UserTypeEnum::TRAINEE)->first();
        $this->actingAs($trainee)->get('/admin/settings')->assertForbidden();
        $this->actingAs($trainee)->post("/admin/offers/{$pending->id}/reject")->assertForbidden();
    }

    public function test_admin_sees_bookings_and_booking_details(): void
    {
        $this->seed([PermissionSeeder::class, AdminSeeder::class, LocationSeeder::class, CatalogSeeder::class, DemoSeeder::class]);
        $this->withoutMiddleware([
            \Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect::class,
            \Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter::class,
        ]);
        $admin = User::where('email', env('ADMIN_EMAIL', 'admin@admin.com'))->first();
        $trainee = User::where('type', UserTypeEnum::TRAINEE)->first();
        $service = \App\Models\GymService::first();

        $make = fn (string $status, array $extra = []) => \App\Models\Booking::create(array_merge([
            'code' => 'BK' . random_int(10000, 99999), 'trainee_id' => $trainee->id, 'gym_id' => $service->gym_id, 'gym_service_id' => $service->id,
            'booking_date' => today(), 'tier' => 'peak', 'window_starts_at' => '18:00:00', 'window_ends_at' => '22:00:00',
            'price' => 120, 'status' => $status,
        ], $extra));

        $disputed = $make('disputed', ['checked_in_at' => now(), 'disputed_at' => now(), 'dispute_reason' => 'Paid twice']);
        $make('completed');
        $make('booked');
        \App\Models\CashPayment::create([
            'gym_id' => $service->gym_id, 'trainee_id' => $trainee->id, 'payable_type' => $disputed->getMorphClass(), 'payable_id' => $disputed->id,
            'amount' => 120, 'commission_rate' => 10, 'commission_amount' => 12, 'status' => 'pending',
        ]);

        $this->actingAs($admin)->get('/admin/bookings')->assertOk()->assertSee($trainee->name)->assertSee($disputed->code);
        $this->actingAs($admin)->get("/admin/bookings?status=disputed&gym_id={$service->gym_id}&q=" . urlencode($trainee->name) . '&from=' . today()->toDateString())
            ->assertOk()->assertSee($disputed->code);
        $this->actingAs($admin)->get('/admin/bookings?q=nobody-matches')->assertOk()->assertDontSee($disputed->code);
        $this->actingAs($admin)->get("/admin/bookings/{$disputed->id}")->assertOk()
            ->assertSee('Paid twice')->assertSee($trainee->name)->assertSee($disputed->gym->name_ar);

        $this->actingAs($trainee)->get('/admin/bookings')->assertForbidden();

        // the disputed amount is settled here, once
        $url = "/admin/bookings/{$disputed->id}";
        $this->actingAs($admin)->get($url)->assertSee(route('Admin.bookings.dispute', $disputed), false);
        $this->actingAs($trainee)->postJson("$url/dispute", ['amount' => 100])->assertForbidden();
        $this->actingAs($admin)->postJson("$url/dispute", ['amount' => -5])->assertStatus(422);
        $this->actingAs($admin)->post("$url/dispute", ['amount' => 100])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('completed', $disputed->fresh()->status->value);
        $this->actingAs($admin)->get($url)->assertOk()->assertSee(egp(100))->assertDontSee('id="settle-title"', false);
        $this->actingAs($admin)->postJson("$url/dispute?amount=0")->assertStatus(409);
    }

    public function test_admin_creates_owner_with_gym_and_adds_another_gym(): void
    {
        $this->seed([PermissionSeeder::class, AdminSeeder::class, LocationSeeder::class]);
        $this->withoutMiddleware([
            \Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect::class,
            \Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter::class,
        ]);
        $admin = User::where('email', env('ADMIN_EMAIL', 'admin@admin.com'))->first();
        $cairo = \App\Models\City::where('name_en', 'Cairo')->first();

        $this->actingAs($admin)->get('/admin/gyms/create')->assertOk()->assertSee('gym[name_ar]', false);

        $this->actingAs($admin)->post('/admin/gyms', [
            'name' => 'Owner', 'email' => 'owner@x.test', 'phone' => '01011111111', 'password' => 'password', 'is_active' => 1,
            'gym'  => ['name_ar' => 'جيم', 'name_en' => 'Gym', 'city_id' => $cairo->id, 'region_id' => $cairo->regions()->value('id'), 'approve' => 1],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $owner = User::where('email', 'owner@x.test')->first();
        $this->assertTrue($owner->isGymOwner());
        $this->assertNotNull($owner->wallet);
        $this->assertSame('approved', $owner->ownedGyms()->first()->status->value);

        // second gym for the same owner, left pending
        $this->actingAs($admin)->get("/admin/gyms/{$owner->id}/add-gym")->assertOk();
        $this->actingAs($admin)->post("/admin/gyms/{$owner->id}/add-gym", [
            'gym' => ['name_ar' => 'فرع', 'name_en' => 'Second', 'city_id' => $cairo->id, 'approve' => 0],
        ])->assertRedirect();
        $this->assertSame(['approved', 'pending_review'], $owner->ownedGyms()->orderBy('id')->get()->map(fn ($g) => $g->status->value)->all());

        $this->actingAs($admin)->get("/admin/gyms/{$owner->id}")->assertOk()->assertSee('Second');
    }

    public function test_template_json_actions_and_commissions_form(): void
    {
        $this->seed([PermissionSeeder::class, AdminSeeder::class, LocationSeeder::class, CatalogSeeder::class]);
        $this->withoutMiddleware([
            \Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect::class,
            \Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter::class,
        ]);
        $admin = User::where('email', env('ADMIN_EMAIL', 'admin@admin.com'))->first();
        $service = \App\Models\Service::first();
        $city = \App\Models\City::first();

        // switches answer JSON with a message
        $this->actingAs($admin)->patchJson("/admin/switches/services/{$service->id}", ['enabled' => false])
            ->assertOk()->assertJsonStructure(['message']);
        $this->assertFalse($service->fresh()->is_visible);
        $this->actingAs($admin)->patchJson('/admin/switches/features/freeze', ['enabled' => false])->assertOk();
        $this->assertFalse(app(\App\Services\SettingService::class)->get('feature_freeze_enabled'));
        $this->actingAs($admin)->patchJson("/admin/switches/governorates/{$city->id}", ['enabled' => true])->assertOk();
        $this->assertTrue($city->fresh()->is_active);
        $this->actingAs($admin)->patchJson('/admin/switches/features/unknown', ['enabled' => true])->assertNotFound();

        // commissions page saves rates and fees
        $this->actingAs($admin)->put('/admin/settings/commissions', [
            'rates' => [$service->id => 12.5],
            'freeze_fee_rate' => 30, 'freeze_platform_share' => 30, 'sale_seller_fee_rate' => 4, 'sale_buyer_fee_rate' => 6, 'sale_platform_rate' => 4,
            'low_balance_threshold' => 150, 'low_balance_repeat_hours' => 12, 'owner_signup_credit' => 300, 'marketing_fee' => 0, 'offer_publishing_fee' => 30,
            'marketing_paid' => 0,
        ])->assertRedirect('/admin/settings/commissions')->assertSessionHasNoErrors();
        $this->assertEquals(12.5, (float) $service->fresh()->commission_rate);
        $this->assertEquals(6.0, app(\App\Services\SettingService::class)->get('sale_buyer_fee_rate'));
        $this->assertEquals(300.0, app(\App\Services\SettingService::class)->get('owner_signup_credit'));
    }

    /**
     * Client change request 2026-12, step 11: the plans pages list subscriptions (check-in days),
     * freezes (fee owed / paid) and resales (fees, platform fee); the Commissions page groups the
     * freeze, resale and renewal settings and the generic page leaves them alone; revenue has
     * freeze and sale lines, old rows re-labelled.
     */
    public function test_plans_pages_commission_groups_and_revenue_lines(): void
    {
        $this->seed([PermissionSeeder::class, AdminSeeder::class, LocationSeeder::class, CatalogSeeder::class, DemoSeeder::class]);
        $this->seed(\Database\Seeders\GodgyDemoSeeder::class);
        $admin = User::where('email', env('ADMIN_EMAIL', 'admin@admin.com'))->first();
        $this->withoutMiddleware([
            \Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect::class,
            \Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter::class,
        ]);

        $plan = \App\Models\Subscription::whereHas('freezes')->first();
        $this->actingAs($admin)->get('/admin/plans/subscriptions')->assertOk()->assertSee($plan->trainee->name);
        $this->actingAs($admin)->get('/admin/plans/freezes?fee_status=owed')->assertOk()
            ->assertSee(__('Unfreeze waiting for the gym'));
        $sale = \App\Models\SubscriptionSale::whereNotNull('booking_id')->first();
        $this->actingAs($admin)->get('/admin/plans/resales?status=reserved')->assertOk()->assertSee($sale->buyer->name)
            ->assertSee(egp($sale->platform_fee));
        $this->actingAs(User::where('type', UserTypeEnum::TRAINEE)->first())->get('/admin/plans/resales')->assertForbidden();

        // a seller who says they weren't paid: listed, and settled by hand
        $sale->update(['status' => 'completed', 'transferred_at' => now(), 'seller_paid_at' => now(), 'seller_confirmed_at' => null,
            'payout_disputed_at' => now(), 'payout_dispute_reason' => 'Nobody paid me']);
        $this->actingAs($admin)->get('/admin/plans/resales?payout=disputed')->assertOk()->assertSee('Nobody paid me')
            ->assertSee(route('Admin.plans.resales.payout', ['sale' => $sale, 'paid' => 0]), false);
        $this->actingAs(User::where('type', UserTypeEnum::TRAINEE)->first())->postJson("/admin/plans/resales/{$sale->id}/payout?paid=1")->assertForbidden();
        $this->actingAs($admin)->postJson("/admin/plans/resales/{$sale->id}/payout?paid=1")->assertOk();
        $this->assertNotNull($sale->fresh()->seller_confirmed_at);
        $this->actingAs($admin)->postJson("/admin/plans/resales/{$sale->id}/payout?paid=0")->assertStatus(409);

        // Commissions: freeze, resale and renewal groups, validated
        $this->actingAs($admin)->get('/admin/settings/commissions')->assertOk()
            ->assertSee('name="freeze_packages"', false)->assertSee('name="resale_min_accept_percent"', false)
            ->assertSee('name="sale_platform_rate"', false)->assertSee('name="renewal_window_days"', false);
        $base = [
            'freeze_fee_rate' => 30, 'freeze_platform_share' => 30, 'sale_seller_fee_rate' => 3, 'sale_buyer_fee_rate' => 5,
            'sale_platform_rate' => 5, 'low_balance_threshold' => 100, 'low_balance_repeat_hours' => 24, 'marketing_fee' => 0,
            'offer_publishing_fee' => 30, 'marketing_paid' => 0,
        ];
        $this->actingAs($admin)->put('/admin/settings/commissions', $base + ['resale_min_accept_percent' => 120])
            ->assertSessionHasErrors('resale_min_accept_percent');
        $this->actingAs($admin)->put('/admin/settings/commissions', $base + ['freeze_packages' => '3,40'])
            ->assertSessionHasErrors('freeze_packages');
        $this->actingAs($admin)->put('/admin/settings/commissions', $base + ['freeze_packages' => ' 7, 3,10,3', 'resale_min_accept_percent' => 85, 'renewal_window_days' => 5])
            ->assertRedirect('/admin/settings/commissions')->assertSessionHasNoErrors();
        $settings = app(\App\Services\SettingService::class);
        $this->assertSame('3,7,10', (string) $settings->get('freeze_packages'));
        $this->assertEquals(85, $settings->get('resale_min_accept_percent'));
        $this->assertEquals(5, $settings->get('renewal_window_days'));

        // the generic settings page no longer shows (or overwrites) them
        $this->actingAs($admin)->get('/admin/settings')->assertOk()->assertDontSee('name="resale_min_accept_percent"', false)
            ->assertDontSee('name="freeze_packages"', false);
        $generic = collect(\App\Services\SettingService::DEFAULTS)->except(\App\Services\SettingService::COMMISSIONS_PAGE)
            ->map(fn ($meta, $key) => $settings->get($key))->map(fn ($v) => is_bool($v) ? (int) $v : $v)->all();
        $this->actingAs($admin)->put('/admin/settings', $generic)->assertSessionHasNoErrors();
        $this->assertEquals(85, $settings->get('resale_min_accept_percent'));

        // revenue: old freeze / sale fees stored as commission move to their own lines
        $freeze = \App\Models\SubscriptionFreeze::first();
        $old = \App\Models\PlatformTransaction::create([
            'type' => 'commission', 'amount' => 16, 'gym_id' => $plan->gym_id, 'user_id' => $plan->gym->owner_id,
            'reference_type' => 'subscription_freeze', 'reference_id' => $freeze->id, 'description' => 'old freeze share',
        ]);
        (require database_path('migrations/2026_12_20_000005_platform_revenue_freeze_and_sale_lines.php'))->up();
        $this->assertSame('freeze', $old->fresh()->type->value);
        $this->actingAs($admin)->get('/admin/finance/revenue')->assertOk()->assertSee(__('Freeze fees'))->assertSee(__('Resale fees'));
    }
}
