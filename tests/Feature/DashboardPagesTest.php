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
}
