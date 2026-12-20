<?php

namespace Tests\Feature;

use App\Enums\GymStatusEnum;
use App\Enums\UserTypeEnum;
use App\Models\City;
use App\Models\Gym;
use App\Models\Service;
use App\Models\User;
use Database\Seeders\AdminSeeder;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\LocationSeeder;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * The «أي وقت» window and the catalog-only services (client change request 2026-12, step 1):
 * - subscriptions are priced in four windows, visits in three; any time costs the most;
 * - a gym only offers admin catalog rows (two sections), never a name of its own.
 */
class CatalogServicesTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1';

    private User $owner;
    private User $admin;
    private Gym $gym;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, LocationSeeder::class, CatalogSeeder::class]);

        $this->admin = User::create(['name' => 'Admin', 'email' => 'a@test.test', 'password' => 'password']);
        $this->owner = User::create(['name' => 'Owner', 'email' => 'o@test.test', 'phone' => '+201000000010', 'password' => 'password', 'type' => UserTypeEnum::GYM]);

        Sanctum::actingAs($this->owner);
        $cairo = City::where('name_en', 'Cairo')->first();
        $id = $this->postJson(self::API . '/owner/gyms', [
            'name' => 'Iron House', 'branch_name' => '', 'governorate_id' => $cairo->id, 'area_id' => $cairo->regions()->value('id'),
            'address' => 'Abbas El Akkad St.', 'equipment' => ['cardio'], 'opens_at' => '06:00', 'closes_at' => '23:00',
        ])->assertCreated()->json('data.id');
        $this->gym = Gym::find($id);
    }

    private function windows(int $peak, int $mid, int $off, ?int $any = null, ?int $max = null): array
    {
        $w = [
            ['window' => 'off_peak', 'from' => '06:00', 'to' => '11:59', 'price' => $off],
            ['window' => 'mid', 'from' => '12:00', 'to' => '16:59', 'price' => $mid],
            ['window' => 'peak', 'from' => '17:00', 'to' => '23:59', 'price' => $peak],
        ];
        if ($any !== null) {
            // any time spans the opening hours, over the other windows, and may cross midnight
            $w[] = ['window' => 'any_time', 'from' => '06:00', 'to' => '00:00', 'price' => $any];
        }

        return $max ? array_map(fn ($x) => $x + ['max_attendance' => $max], $w) : $w;
    }

    private function key(string $en, string $category): string
    {
        return Service::where('name_en', $en)->where('category', $category)->value('key');
    }

    public function test_catalog_has_two_sections_and_templates_say_how_to_price_them(): void
    {
        $this->assertSame('subscription', Service::where('name_en', 'Monthly subscription')->first()->category->value);
        $this->assertNotSame($this->key('Swimming pool', 'visit'), $this->key('Swimming pool', 'subscription'));

        $templates = collect($this->getJson(self::API . '/owner/service-templates')->assertOk()->json('data'));
        $plan  = $templates->firstWhere('key', $this->key('Swimming pool', 'subscription'));
        $visit = $templates->firstWhere('key', $this->key('Swimming pool', 'visit'));

        $this->assertSame('subscription', $plan['category']);
        $this->assertSame(['monthly', 'quarterly'], $plan['kinds']);
        $this->assertSame(['peak', 'mid', 'off_peak', 'any_time'], $plan['window_kinds']);
        $this->assertSame('visit', $visit['category']);
        $this->assertSame(['add_on'], $visit['kinds']);
        $this->assertSame(['peak', 'mid', 'off_peak'], $visit['window_kinds']);
    }

    public function test_a_gym_only_adds_catalog_services_once_per_kind(): void
    {
        $url = self::API . "/owner/gyms/{$this->gym->id}/services";

        // no free names any more: without a catalog row nothing is saved
        $this->postJson($url, ['name' => 'My own class', 'kind' => 'add_on', 'daily_capacity' => 5, 'windows' => $this->windows(30, 20, 10)])
            ->assertStatus(422)->assertJsonValidationErrors('template');

        $sauna = $this->postJson($url, ['template' => 'sauna', 'name' => 'Ignored', 'daily_capacity' => 5, 'windows' => $this->windows(30, 20, 10)])
            ->assertCreated()->assertJsonPath('data.name', 'Sauna')->assertJsonPath('data.kind', 'add_on')
            ->assertJsonPath('data.category', 'visit')->assertJsonPath('data.template', 'sauna')->json('data.id');
        $this->assertNull($this->gym->services()->find($sauna)->name);

        $this->postJson($url, ['template' => 'sauna', 'daily_capacity' => 5, 'windows' => $this->windows(30, 20, 10)])
            ->assertStatus(422)->assertJsonValidationErrors('template');

        // a visit row can't become a plan; a plan row is monthly or quarterly, once each
        $this->postJson($url, ['template' => 'sauna', 'kind' => 'monthly', 'daily_capacity' => 5, 'windows' => $this->windows(30, 20, 10)])
            ->assertStatus(422)->assertJsonValidationErrors('kind');
        $plan = $this->key('Swimming pool', 'subscription');
        $this->postJson($url, ['template' => $plan, 'kind' => 'monthly', 'daily_capacity' => 5, 'windows' => $this->windows(900, 800, 700, 1000)])
            ->assertCreated()->assertJsonPath('data.window_kinds', ['peak', 'mid', 'off_peak', 'any_time']);
        $this->postJson($url, ['template' => $plan, 'kind' => 'quarterly', 'daily_capacity' => 5, 'windows' => $this->windows(2400, 2000, 1600, 2800)])
            ->assertCreated()->assertJsonPath('data.duration_days', 90);

        // the catalog row is fixed after creation
        $this->putJson(self::API . "/owner/services/{$sauna}", ['template' => 'yoga', 'daily_capacity' => 7, 'windows' => $this->windows(30, 20, 10)])
            ->assertOk()->assertJsonPath('data.template', 'sauna')->assertJsonPath('data.daily_capacity', 7);
    }

    public function test_any_time_is_for_subscriptions_and_costs_the_most(): void
    {
        $url  = self::API . "/owner/gyms/{$this->gym->id}/services";
        $plan = ['template' => 'monthly_subscription', 'kind' => 'monthly', 'daily_capacity' => 50];

        $this->postJson($url, ['template' => 'day_pass', 'daily_capacity' => 5, 'windows' => $this->windows(100, 80, 60, 150)])
            ->assertStatus(422)->assertJsonValidationErrors('windows.any_time.price');

        $this->postJson($url, $plan + ['windows' => $this->windows(900, 750, 600, 900)])
            ->assertStatus(422)->assertJsonValidationErrors('windows.any_time.price');

        $this->postJson($url, $plan + ['windows' => $this->windows(900, 750, 600, 1100)])
            ->assertCreated()->assertJsonPath('data.windows.3.window', 'any_time')->assertJsonPath('data.windows.3.price', 1100);
    }

    public function test_submission_prices_four_windows_for_plans_and_three_for_visits(): void
    {
        $url  = self::API . "/owner/gyms/{$this->gym->id}/submit";
        $plan = ['template' => 'monthly_subscription', 'kind' => 'monthly', 'negotiation_enabled' => false];

        $this->postJson($url, ['services' => [$plan + ['windows' => $this->windows(900, 750, 600, null, 30)]]])
            ->assertStatus(422)->assertJsonValidationErrors('services.0.windows');
        $this->postJson($url, ['services' => [['template' => 'day_pass', 'name' => 'x', 'windows' => $this->windows(100, 80, 60, 150, 30)]]])
            ->assertStatus(422)->assertJsonValidationErrors('services.0.windows');
        $this->postJson($url, ['services' => [['template' => null, 'name' => 'Gym session', 'kind' => 'day_pass', 'windows' => $this->windows(100, 80, 60, null, 30)]]])
            ->assertStatus(422)->assertJsonValidationErrors('services.0.template');
        $this->postJson($url, ['services' => [
            ['template' => 'day_pass', 'windows' => $this->windows(100, 80, 60, null, 30)],
            ['template' => 'day_pass', 'windows' => $this->windows(100, 80, 60, null, 30)],
        ]])->assertStatus(422)->assertJsonValidationErrors('services.1.template');

        $this->postJson($url, ['services' => [
            ['template' => 'day_pass', 'windows' => $this->windows(100, 80, 60, null, 30)],
            $plan + ['windows' => $this->windows(900, 750, 600, 1100, 30)],
        ]])->assertOk()->assertJsonPath('data.approval_status', 'pending_review')->assertJsonCount(2, 'data.services')
            ->assertJsonPath('data.services.0.name', 'Day pass');
    }

    public function test_admin_catalog_has_two_sections_and_adds_twins(): void
    {
        $this->seed(AdminSeeder::class);
        $this->actingAs(User::where('email', env('ADMIN_EMAIL', 'admin@admin.com'))->first());
        // routes are registered without the locale prefix in tests
        $this->withoutMiddleware([
            \Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect::class,
            \Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter::class,
        ]);

        $this->get('/admin/services?category=visit')->assertOk()->assertSee('Visit services')->assertSee('Sauna');

        $this->post('/admin/services', [
            'category' => 'visit', 'name_ar' => 'بيلاتس', 'name_en' => 'Pilates', 'kind' => 'add_on',
            'commission_rate' => 10, 'is_visible' => 1, 'add_twin' => 1,
        ])->assertRedirect();

        $this->assertSame(['subscription', 'visit'], Service::where('name_en', 'Pilates')->orderBy('category')->pluck('category')->map->value->all());
        $this->assertSame('monthly', Service::where('name_en', 'Pilates')->where('category', 'subscription')->first()->kind->value);
    }
}
