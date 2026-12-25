<?php

namespace Tests\Feature;

use App\Enums\GymStatusEnum;
use App\Enums\UserTypeEnum;
use App\Models\City;
use App\Models\Gym;
use App\Models\PlatformTransaction;
use App\Models\Subscription;
use App\Models\TopupPackage;
use App\Models\TopupRequest;
use App\Models\User;
use App\Services\SettingService;
use App\Services\TopupService;
use App\Services\WalletService;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\LocationSeeder;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * End-to-end flows through the v1 API, as LARAVEL_API_CONTRACT.md (2026-12-04) defines them.
 * Business time zone is Africa/Cairo (UTC+2): 06:00 UTC = 08:00 local, inside the off_peak window.
 */
class PlatformFlowTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1';

    private User $owner;
    private User $trainee;
    private User $reception;
    private User $admin;
    private Gym $gym;
    private int $dayPassId;
    private int $monthlyId;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-21 06:00:00', 'UTC'));
        Storage::fake('public');

        $this->seed([PermissionSeeder::class, LocationSeeder::class, CatalogSeeder::class]);

        $this->admin   = User::create(['name' => 'Admin', 'email' => 'a@test.test', 'password' => 'password']);
        $this->owner   = User::create(['name' => 'Owner', 'email' => 'o@test.test', 'phone' => '+201000000010', 'password' => 'password', 'type' => UserTypeEnum::GYM]);
        $this->trainee = User::create(['name' => 'Trainee Person', 'email' => 't@test.test', 'phone' => '+201000000011', 'password' => 'password', 'type' => UserTypeEnum::TRAINEE]);
    }

    private function windows(int $peak, int $mid, int $off, ?int $max = null): array
    {
        $w = [
            ['window' => 'off_peak', 'from' => '06:00', 'to' => '11:59', 'price' => $off],
            ['window' => 'mid', 'from' => '12:00', 'to' => '16:59', 'price' => $mid],
            ['window' => 'peak', 'from' => '17:00', 'to' => '23:59', 'price' => $peak],
        ];

        return $max ? array_map(fn ($x) => $x + ['max_attendance' => $max], $w) : $w;
    }

    private function book(int $serviceId, string $date = '2026-11-21', string $window = 'off_peak', array $extra = [])
    {
        return $this->postJson(self::API . '/bookings', ['gym_id' => $this->gym->id, 'service_id' => $serviceId, 'date' => $date, 'window' => $window] + $extra);
    }

    /** Owner wizard (create, photos, submit), admin approves, owner adds services and reception, 1050 balance. */
    private function approvedGym(): Gym
    {
        Sanctum::actingAs($this->owner);
        $cairo = City::where('name_en', 'Cairo')->first();

        $gym = $this->postJson(self::API . '/owner/gyms', [
            'name' => 'Iron House', 'branch_name' => '', 'governorate_id' => $cairo->id, 'area_id' => $cairo->regions()->value('id'),
            'address' => 'Abbas El Akkad St.', 'equipment' => ['cardio', 'pool'], 'opens_at' => '06:00', 'closes_at' => '23:00',
        ])->assertCreated()->assertJsonPath('data.approval_status', 'draft')->assertJsonPath('data.branch_name', 'Main branch')->json('data');

        $this->post(self::API . "/owner/gyms/{$gym['id']}/photos", ['images' => [UploadedFile::fake()->image('a.jpg')]], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonCount(1, 'data.photos');

        $this->postJson(self::API . "/owner/gyms/{$gym['id']}/submit", ['services' => []])->assertStatus(422)->assertJsonValidationErrors('services');
        $this->postJson(self::API . "/owner/gyms/{$gym['id']}/submit", ['services' => [[
            'template' => 'crossfit', 'kind' => 'add_on', 'windows' => $this->windows(150, 120, 90, 40),
            'negotiation_enabled' => true, 'min_accepted_price' => 100,
        ]]])->assertStatus(422)->assertJsonValidationErrors('services.0.min_accepted_price');
        $this->postJson(self::API . "/owner/gyms/{$gym['id']}/submit", ['services' => [[
            'template' => 'crossfit', 'kind' => 'add_on', 'windows' => $this->windows(150, 120, 90, 40),
            'negotiation_enabled' => false, 'min_accepted_price' => null,
        ]]])->assertOk()->assertJsonPath('data.approval_status', 'pending_review')->assertJsonCount(1, 'data.services');

        Gym::find($gym['id'])->update(['status' => GymStatusEnum::APPROVED, 'freeze_enabled' => true, 'negotiation_enabled' => true, 'sale_enabled' => true]);
        $this->gym = Gym::find($gym['id']);

        $this->dayPassId = $this->postJson(self::API . "/owner/gyms/{$gym['id']}/services", [
            'template' => 'day_pass', 'daily_capacity' => 2, 'negotiation_enabled' => true, 'min_accepted_price' => 50,
            'windows' => $this->windows(100, 80, 60),
        ])->assertCreated()->assertJsonPath('data.windows.0.window', 'peak')->assertJsonPath('data.min_accepted_price', 50)->json('data.id');

        $this->monthlyId = $this->postJson(self::API . "/owner/gyms/{$gym['id']}/services", [
            'template' => 'monthly_subscription', 'kind' => 'monthly', 'duration_days' => 30, 'daily_capacity' => 50, 'windows' => $this->windows(900, 750, 600),
        ])->assertCreated()->assertJsonPath('data.duration_days', 30)->json('data.id');

        $branchId = $gym['branches'][0]['id'];
        $this->postJson(self::API . "/owner/gyms/{$gym['id']}/staff", ['name' => 'Re', 'phone' => '123', 'branch_id' => $branchId, 'role' => 'reception'])
            ->assertStatus(422)->assertJsonValidationErrors(['name', 'phone']);
        $this->postJson(self::API . "/owner/gyms/{$gym['id']}/staff", [
            'name' => 'Mona Ali', 'phone' => '+201000000012', 'branch_id' => $branchId, 'role' => 'reception',
        ])->assertCreated()->assertJsonPath('data.permissions', ['confirm_entry_cash', 'confirm_freeze_resale']);
        $this->postJson(self::API . "/owner/gyms/{$gym['id']}/staff", [
            'name' => 'Mona Ali', 'phone' => '+201000000012', 'branch_id' => $branchId, 'role' => 'reception',
        ])->assertStatus(409);
        $this->reception = User::where('phone', '+201000000012')->first();

        $this->post(self::API . '/owner/top-ups', [
            'package_id' => TopupPackage::where('name_en', 'Silver package')->value('id'), 'method' => 'vodafone_cash',
            'reference' => 'VC-12345', 'receipt' => UploadedFile::fake()->image('r.jpg'),
        ], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.reference', 'VC-12345');
        app(TopupService::class)->approve(TopupRequest::first(), $this->admin);

        return $this->gym;
    }

    private function balance(): float
    {
        return (float) app(WalletService::class)->walletOf($this->owner)->balance;
    }

    public function test_register_login_me_and_errors(): void
    {
        $this->postJson(self::API . '/auth/register', [
            'full_name' => 'Ahmed Hassan', 'email' => 'new@test.test', 'phone' => '+201001234567',
            'password' => 'password1', 'password_confirmation' => 'password1', 'role' => 'owner',
        ])->assertCreated()->assertJsonStructure(['data' => ['token', 'user' => ['id', 'full_name', 'role', 'permissions', 'gym_ids']]])
            ->assertJsonPath('data.user.role', 'owner')->assertJsonPath('data.user.gym_ids', []);

        $this->postJson(self::API . '/auth/register', ['full_name' => 'x'])->assertStatus(422)->assertJsonStructure(['message', 'errors' => ['full_name', 'email']]);

        $this->postJson(self::API . '/auth/login', ['email' => 'new@test.test', 'password' => 'wrong'])->assertStatus(422)->assertJsonStructure(['errors' => ['email']]);
        $token = $this->postJson(self::API . '/auth/login', ['email' => 'new@test.test', 'password' => 'password1'])->assertOk()->json('data.token');

        $this->getJson(self::API . '/me')->assertStatus(401);
        $this->withToken($token)->getJson(self::API . '/me')->assertOk()->assertJsonPath('data.full_name', 'Ahmed Hassan');
        $this->withToken($token)->putJson(self::API . '/me', ['full_name' => 'Ah'])->assertStatus(422)->assertJsonValidationErrors('full_name');

        $this->getJson(self::API . '/governorates')->assertOk()->assertJsonStructure(['data' => [['id', 'name']]]);
        $this->getJson(self::API . '/governorates/999999/areas')->assertNotFound()->assertJsonPath('message', 'Governorate not found.');
        $this->getJson(self::API . '/app-configs')->assertOk()
            ->assertJsonPath('data.negotiation_attempts', 3)->assertJsonPath('data.commission_rate', 0.1)
            ->assertJsonPath('data.freeze_fee_rate', 0.3)->assertJsonPath('data.freeze_options', [3, 7, 10]);
    }

    public function test_trainee_cannot_open_owner_routes_and_arabic_messages(): void
    {
        Sanctum::actingAs($this->trainee);
        $this->getJson(self::API . '/owner/gyms')->assertForbidden()->assertJsonPath('message', 'This is for gym owners and their staff.');
        $this->getJson(self::API . '/gyms/999999', ['Accept-Language' => 'ar'])->assertNotFound()->assertJsonPath('message', 'الجيم غير موجود.');
    }

    public function test_pending_gym_hidden_until_approved_and_one_pending_topup(): void
    {
        $gym = $this->approvedGym();
        $gym->update(['status' => GymStatusEnum::PENDING]);

        Sanctum::actingAs($this->trainee);
        $this->getJson(self::API . "/gyms/{$gym->id}")->assertNotFound()->assertJsonPath('message', 'Gym not found.');
        $gym->update(['status' => GymStatusEnum::APPROVED]);
        $this->getJson(self::API . "/gyms/{$gym->id}")->assertOk()
            ->assertJsonStructure(['data' => ['id', 'name', 'is_open_now', 'review_count', 'photos', 'services' => [['id', 'name', 'kind', 'windows' => [['window', 'from', 'to', 'price']]]]]])
            ->assertJsonPath('data.equipment', ['cardio', 'pool']);
        $this->getJson(self::API . "/gyms/{$gym->id}/services/{$this->dayPassId}/availability?date=2026-11-21")
            ->assertOk()->assertJsonPath('data.0.spots_left', 2);
        $this->getJson(self::API . '/gyms?equipment[]=pool&sort=rating')->assertOk()->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.data.0.from_price', 60)->assertJsonCount(1, 'data.data.0.photos');
        // the slider's bounds come from the server: the price range of what the other filters keep
        $this->getJson(self::API . '/gyms?equipment[]=pool&max_price=10&per_page=1')->assertOk()->assertJsonPath('data.total', 0)
            ->assertJsonPath('data.stats.min_price', 60)->assertJsonPath('data.stats.max_price', 60);

        Sanctum::actingAs($this->owner);
        $this->getJson(self::API . '/owner/wallet')->assertJsonPath('data.balance', 1050)->assertJsonPath('data.package_total', 1050);
        $pkg = TopupPackage::where('name_en', 'Bronze package')->value('id');
        $send = fn () => $this->post(self::API . '/owner/top-ups', [
            'package_id' => $pkg, 'method' => 'insta_pay', 'reference' => 'IP-5512', 'receipt' => UploadedFile::fake()->image('r.jpg'),
        ], ['Accept' => 'application/json']);
        $send()->assertCreated();
        $send()->assertStatus(409);
        $this->getJson(self::API . '/owner/wallet')->assertJsonPath('data.pending_top_up.method', 'insta_pay');
    }

    public function test_booking_qr_reception_commission_and_review(): void
    {
        $gym = $this->approvedGym();
        $before = $this->balance();

        Sanctum::actingAs($this->trainee);
        $booking = $this->withHeader('Idempotency-Key', 'k-1')->postJson(self::API . '/bookings', [
            'gym_id' => $gym->id, 'service_id' => $this->dayPassId, 'date' => '2026-11-21', 'window' => 'off_peak',
        ])->assertCreated()->assertJsonPath('data.amount', 60)->assertJsonPath('data.status', 'booked')->json('data');

        // the same key does not book twice
        $this->withHeader('Idempotency-Key', 'k-1')->postJson(self::API . '/bookings', [
            'gym_id' => $gym->id, 'service_id' => $this->dayPassId, 'date' => '2026-11-21', 'window' => 'off_peak',
        ])->assertCreated()->assertJsonPath('data.id', $booking['id']);

        Sanctum::actingAs($this->reception);
        $this->postJson(self::API . '/owner/reception/check', ['gym_id' => $gym->id])->assertStatus(422)->assertJsonValidationErrors('code');
        $this->postJson(self::API . '/owner/reception/check', ['gym_id' => $gym->id, 'qr' => 'godgy:booking:' . $booking['id'] . ':forged'])
            ->assertOk()->assertJsonPath('data.is_valid', false)->assertJsonPath('data.booking_id', 0);
        $this->postJson(self::API . '/owner/reception/check', ['gym_id' => $gym->id, 'qr' => $booking['qr_payload']])
            ->assertOk()->assertJsonPath('data.is_valid', true)->assertJsonPath('data.cash_to_collect', 60)
            ->assertJsonPath('data.commission', 6)->assertJsonPath('data.commission_rate', 0.1);

        $this->postJson(self::API . "/owner/reception/{$booking['id']}/confirm", ['gym_id' => $gym->id, 'amount_received' => 50, 'add_on_ids' => []])
            ->assertStatus(422)->assertJsonValidationErrors('amount_received');
        $confirmation = $this->postJson(self::API . "/owner/reception/{$booking['id']}/confirm", ['gym_id' => $gym->id, 'amount_received' => 60, 'add_on_ids' => []])
            ->assertOk()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.commission', 6)->json('data');
        // a retry answers the same confirmation
        $this->postJson(self::API . "/owner/reception/{$booking['id']}/confirm", ['gym_id' => $gym->id, 'amount_received' => 60, 'add_on_ids' => []])
            ->assertOk()->assertJsonPath('data.reference', $confirmation['reference']);

        // commission is taken at confirm time, as an `entry`
        $this->assertEquals($before - 6, $this->balance());

        Sanctum::actingAs($this->trainee);
        $this->getJson(self::API . "/bookings/{$booking['id']}")->assertJsonPath('data.pending_cash_amount', 60)->assertJsonPath('data.status', 'cash_confirmed');
        $this->postJson(self::API . "/bookings/{$booking['id']}/approve-cash")->assertOk()
            ->assertJsonPath('data.status', 'completed')->assertJsonPath('data.pending_cash_amount', null);
        $this->assertEquals($before - 6, $this->balance());
        $this->assertEquals(6, (float) PlatformTransaction::sum('amount'));

        Sanctum::actingAs($this->reception);
        $this->getJson(self::API . "/owner/reception/{$booking['id']}/operation?gym_id={$gym->id}")->assertOk()->assertJsonPath('data.status', 'approved');
        $this->postJson(self::API . "/owner/reception/{$booking['id']}/rating", ['gym_id' => $gym->id, 'stars' => 4, 'tags' => ['punctual', 'bogus']])
            ->assertOk()->assertJsonPath('data.tags', ['punctual']);

        Sanctum::actingAs($this->owner);
        $this->getJson(self::API . '/owner/ledger?type=entry')->assertJsonPath('data.total', 1)->assertJsonPath('data.data.0.amount', -6);
        $this->getJson(self::API . "/owner/dashboard?gym_id={$gym->id}")->assertOk()
            ->assertJsonPath('data.stats.confirmed_entries_today', 1)->assertJsonPath('data.stats.cash_received_today', 60)
            ->assertJsonPath('data.recent_operations.0.type', 'entry');

        Sanctum::actingAs($this->trainee);
        // stars are the only required part; a blank comment is stored as null
        $this->postJson(self::API . "/bookings/{$booking['id']}/review", ['tags' => ['cleanliness']])->assertStatus(422)->assertJsonValidationErrors('stars');
        $this->postJson(self::API . "/bookings/{$booking['id']}/review", ['stars' => 5, 'tags' => ['cleanliness'], 'comment' => '   '])->assertCreated()->assertJsonPath('data.stars', 5);
        $this->postJson(self::API . "/bookings/{$booking['id']}/review", ['stars' => 5])->assertStatus(409);
        $this->getJson(self::API . "/gyms/{$gym->id}/reviews")->assertOk()->assertJsonPath('data.total', 1)->assertJsonPath('data.data.0.author_name', 'Trainee P.')
            ->assertJsonPath('data.data.0.comment', null)->assertJsonMissingPath('data.data.0.service_name');
        // public summary and filters (client change request 2026-12, step 9b)
        $this->getJson(self::API . "/gyms/{$gym->id}/reviews/summary")->assertOk()->assertJsonPath('data.average', 5)
            ->assertJsonPath('data.total', 1)->assertJsonPath('data.distribution.5', 1)->assertJsonPath('data.distribution.1', 0);
        $this->getJson(self::API . "/gyms/{$gym->id}/reviews?stars=4")->assertJsonPath('data.total', 0);
        $this->getJson(self::API . "/gyms/{$gym->id}/reviews?stars=5")->assertJsonPath('data.total', 1);
        $this->getJson(self::API . "/gyms/{$gym->id}/reviews?with_comment=1")->assertJsonPath('data.total', 0);
        $this->getJson(self::API . "/gyms/{$gym->id}/reviews?stars=9")->assertStatus(422);

        Sanctum::actingAs($this->owner);
        $this->getJson(self::API . "/owner/gyms/{$gym->id}/reviews/summary")->assertJsonPath('data.total', 1)->assertJsonPath('data.distribution.5', 1);
    }

    public function test_code_check_in_dispute_cancel_capacity_and_ownership(): void
    {
        $gym = $this->approvedGym();
        $other = User::create(['name' => 'Other', 'email' => 'x@test.test', 'password' => 'password', 'type' => UserTypeEnum::TRAINEE]);

        Sanctum::actingAs($this->trainee);
        $booking = $this->book($this->dayPassId)->json('data');
        $this->book($this->dayPassId, '2026-11-25')->assertStatus(422)->assertJsonValidationErrors('date');

        Sanctum::actingAs($other);
        $this->getJson(self::API . "/bookings/{$booking['id']}")->assertNotFound()->assertJsonPath('message', 'Booking not found.');
        $this->book($this->dayPassId)->assertCreated();
        // daily capacity 2 reached
        $third = User::create(['name' => 'Third', 'email' => 'y@test.test', 'password' => 'password', 'type' => UserTypeEnum::TRAINEE]);
        Sanctum::actingAs($third);
        $this->book($this->dayPassId)->assertStatus(409)->assertJsonPath('message', 'This window is full — pick another one.');

        $before = $this->balance();
        Sanctum::actingAs($this->reception);
        // the entry code is 4 digits; typed with the old prefix it still works
        $this->assertMatchesRegularExpression('/^\d{4}$/', $booking['code']);
        $this->postJson(self::API . '/owner/reception/check', ['gym_id' => $gym->id, 'code' => 'GD-' . $booking['code']])->assertJsonPath('data.booking_id', $booking['id']);
        $this->postJson(self::API . '/owner/reception/check', ['gym_id' => $gym->id, 'code' => $booking['code']])->assertJsonPath('data.is_valid', true);
        $this->postJson(self::API . "/owner/reception/{$booking['id']}/confirm", ['gym_id' => $gym->id, 'amount_received' => 60])->assertOk();
        $this->postJson(self::API . '/owner/reception/check', ['gym_id' => $gym->id, 'code' => $booking['code']])
            ->assertJsonPath('data.is_valid', false)->assertJsonPath('data.cash_to_collect', 0);
        $this->assertEquals($before - 6, $this->balance());

        Sanctum::actingAs($this->trainee);
        $this->postJson(self::API . "/bookings/{$booking['id']}/cancel")->assertStatus(409);
        $this->postJson(self::API . "/bookings/{$booking['id']}/dispute", ['reason' => 'wrong'])->assertJsonPath('data.status', 'disputed');
        // a dispute returns the commission
        $this->assertEquals($before, $this->balance());

        $tomorrow = $this->book($this->dayPassId, '2026-11-22', 'peak')->json('data');
        $this->postJson(self::API . "/bookings/{$tomorrow['id']}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
    }

    public function test_subscription_purchase_freeze_formula_once_and_unfreeze(): void
    {
        $gym = $this->approvedGym();

        Sanctum::actingAs($this->trainee);
        $booking = $this->book($this->monthlyId)->assertCreated()->assertJsonPath('data.amount', 600)->json('data');

        Sanctum::actingAs($this->reception);
        $this->postJson(self::API . "/owner/reception/{$booking['id']}/confirm", ['gym_id' => $gym->id, 'amount_received' => 600])->assertOk()->assertJsonPath('data.commission', 60);
        Sanctum::actingAs($this->trainee);
        $this->postJson(self::API . "/bookings/{$booking['id']}/approve-cash")->assertOk();

        $sub = $this->getJson(self::API . '/subscriptions')->assertJsonPath('data.0.status', 'active')->assertJsonPath('data.0.plan_kind', 'monthly')
            ->assertJsonPath('data.0.duration_days', 30)->json('data.0');

        // fee = ceil(600 / 30 × 0.30 × 7) = 42
        $this->getJson(self::API . "/subscriptions/{$sub['id']}/freeze-quote?days=7")->assertJsonPath('data.fee', 42);
        $this->getJson(self::API . "/subscriptions/{$sub['id']}/freeze-quote?days=31")->assertStatus(422)->assertJsonValidationErrors('days');
        $endsAt = Subscription::find($sub['id'])->ends_at;

        // a freeze planned for tomorrow starts on its own; cancelling it before then is free and instant
        $this->postJson(self::API . "/subscriptions/{$sub['id']}/freeze", ['days' => 7, 'starts_at' => now()->addDay()->toIso8601ZuluString()])
            ->assertOk()->assertJsonPath('data.status', 'active')->assertJsonPath('data.freeze_used', true)
            ->assertJsonPath('data.freeze.fee', 42)->assertJsonPath('data.freeze.fee_status', 'owed')
            ->assertJsonPath('data.pending_freeze.status', 'confirmed');
        $this->assertEquals($endsAt->copy()->addDays(7), Subscription::find($sub['id'])->ends_at);
        $this->postJson(self::API . "/subscriptions/{$sub['id']}/unfreeze")->assertOk()
            ->assertJsonPath('message', 'Freeze cancelled — your plan runs as before.')
            ->assertJsonPath('data.freeze', null)->assertJsonPath('data.freeze_used', false);
        $this->assertEquals($endsAt, Subscription::find($sub['id'])->ends_at);
        $this->postJson(self::API . "/subscriptions/{$sub['id']}/unfreeze")->assertStatus(409);

        // freeze now: frozen at once, no request to the gym, the end date moves by 7 days
        $this->postJson(self::API . "/subscriptions/{$sub['id']}/freeze", ['days' => 7, 'starts_at' => now()->toIso8601ZuluString()])
            ->assertOk()->assertJsonPath('data.status', 'frozen')->assertJsonPath('data.freeze.unfreeze_requested', false);
        $subscription = Subscription::find($sub['id']);
        $this->assertEquals(37, (int) round($subscription->starts_at->diffInDays($subscription->ends_at)));
        $this->postJson(self::API . "/subscriptions/{$sub['id']}/check-in")->assertStatus(422)->assertJsonPath('code', 'plan_not_active');
        $this->postJson(self::API . "/subscriptions/{$sub['id']}/freeze", ['days' => 3, 'starts_at' => now()->toIso8601ZuluString()])->assertStatus(409);
        Sanctum::actingAs($this->reception);
        $this->getJson(self::API . "/owner/requests?gym_id={$gym->id}&type=freeze")->assertJsonPath('data.total', 0);

        // after 2 days the trainee asks to unfreeze: the gym must collect the fee first
        Carbon::setTestNow(now()->addDays(2));
        Sanctum::actingAs($this->trainee);
        $this->postJson(self::API . "/subscriptions/{$sub['id']}/unfreeze")->assertOk()
            ->assertJsonPath('message', 'Go to the gym and pay EGP 42 to unfreeze your plan.')
            ->assertJsonPath('data.status', 'frozen')->assertJsonPath('data.freeze.unfreeze_requested', true);
        $this->postJson(self::API . "/subscriptions/{$sub['id']}/unfreeze")->assertStatus(409)->assertJsonPath('code', 'unfreeze_already_requested');

        $balance = $this->balance();
        Sanctum::actingAs($this->reception);
        $request = $this->getJson(self::API . "/owner/requests?gym_id={$gym->id}&type=unfreeze")->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.data.0.amount', 42)->json('data.data.0');
        $this->getJson(self::API . "/owner/requests/{$request['id']}")->assertOk()->assertJsonPath('data.freeze.fee', 42)
            ->assertJsonPath('data.freeze.admin_share', 13)->assertJsonPath('data.freeze.ends_early', true)->assertJsonPath('data.freeze.unused_days', 5);

        // not paid: refused, the plan stays frozen and the trainee can ask again
        $this->postJson(self::API . "/owner/requests/{$request['id']}/reject", ['reason' => 'Not paid'])->assertOk();
        Sanctum::actingAs($this->trainee);
        $this->getJson(self::API . "/subscriptions/{$sub['id']}")->assertJsonPath('data.status', 'frozen')->assertJsonPath('data.freeze.unfreeze_requested', false);
        $this->postJson(self::API . "/subscriptions/{$sub['id']}/unfreeze")->assertOk();

        Sanctum::actingAs($this->reception);
        $request = $this->getJson(self::API . "/owner/requests?gym_id={$gym->id}&type=unfreeze")->json('data.data.0');
        $this->postJson(self::API . "/owner/requests/{$request['id']}/confirm")->assertOk()
            ->assertExactJson(['message' => 'EGP 42 received — EGP 13 taken from your package.']);
        $this->postJson(self::API . "/owner/requests/{$request['id']}/confirm")->assertStatus(409);

        // GODGY takes 30 % of 42 = 13 from the package; the 5 frozen days not used come back off the end date
        $this->assertEquals($balance - 13, $this->balance());
        $this->assertTrue(\App\Models\PlatformTransaction::where('type', 'freeze')->where('amount', 13)->exists());
        $fresh = $subscription->fresh();
        $this->assertEquals(32, (int) round($fresh->starts_at->diffInDays($fresh->ends_at)));

        Sanctum::actingAs($this->trainee);
        $this->getJson(self::API . "/subscriptions/{$sub['id']}")->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.freeze', null)->assertJsonPath('data.freeze_used', true);
        $this->postJson(self::API . "/subscriptions/{$sub['id']}/freeze", ['days' => 3, 'starts_at' => now()->toIso8601ZuluString()])->assertStatus(409);
    }

    /**
     * Step 4 migration: a freeze still waiting for the gym under the old flow starts now (fee owed),
     * the plan's end date moves, and its `freeze` request leaves the owner's queue.
     */
    public function test_migration_starts_freezes_waiting_under_the_old_flow(): void
    {
        $gym = $this->approvedGym();
        Sanctum::actingAs($this->trainee);
        $booking = $this->book($this->monthlyId)->assertCreated()->json('data');
        Sanctum::actingAs($this->reception);
        $this->postJson(self::API . "/owner/reception/{$booking['id']}/confirm", ['gym_id' => $gym->id, 'amount_received' => 600])->assertOk();
        Sanctum::actingAs($this->trainee);
        $this->postJson(self::API . "/bookings/{$booking['id']}/approve-cash")->assertOk();

        $migration = require database_path('migrations/2026_12_20_000003_freeze_fee_owed_and_unfreeze_requests.php');
        $migration->down();

        $plan   = Subscription::first();
        $endsAt = $plan->ends_at;
        $freezeId = \Illuminate\Support\Facades\DB::table('subscription_freezes')->insertGetId([
            'subscription_id' => $plan->id, 'days' => 5, 'fee' => 30, 'status' => 'pending_payment',
            'starts_at' => now()->subDay(), 'ends_at' => now()->addDays(4), 'created_at' => now(), 'updated_at' => now(),
        ]);
        app(\App\Services\GymRequestService::class)->open(\App\Enums\GymRequestTypeEnum::FREEZE, $gym, $this->trainee,
            \App\Models\SubscriptionFreeze::find($freezeId), 30.0, 'legacy');

        $migration->up();

        $freeze = \App\Models\SubscriptionFreeze::find($freezeId);
        $this->assertSame('active', $freeze->status->value);
        $this->assertSame('owed', $freeze->fee_status);
        $this->assertTrue($freeze->starts_at->gte(now()->subMinute()));
        $this->assertEquals($endsAt->copy()->addDays(5), $plan->fresh()->ends_at);
        $this->assertTrue($plan->fresh()->freeze_used);
        $this->assertSame(0, \App\Models\GymRequest::pending()->where('type', 'freeze')->count());
        $this->getJson(self::API . "/subscriptions/{$plan->id}")->assertJsonPath('data.status', 'frozen');
    }

    /**
     * Step 4: when the frozen days run out with no confirmed unfreeze, the plan waits for the gym
     * (no check-in, no sale); confirming then just ends the freeze.
     */
    public function test_freeze_days_over_wait_for_the_gym(): void
    {
        $gym = $this->approvedGym();
        Sanctum::actingAs($this->trainee);
        $booking = $this->book($this->monthlyId)->assertCreated()->json('data');
        Sanctum::actingAs($this->reception);
        $this->postJson(self::API . "/owner/reception/{$booking['id']}/confirm", ['gym_id' => $gym->id, 'amount_received' => 600])->assertOk();
        Sanctum::actingAs($this->trainee);
        $this->postJson(self::API . "/bookings/{$booking['id']}/approve-cash")->assertOk();
        $sub = $this->getJson(self::API . '/subscriptions')->json('data.0');

        // fee = ceil(600 / 30 × 0.30 × 3) = 18
        $this->postJson(self::API . "/subscriptions/{$sub['id']}/freeze", ['days' => 3, 'starts_at' => now()->toIso8601ZuluString()])->assertOk();
        $endsAt = Subscription::find($sub['id'])->ends_at;

        Carbon::setTestNow(now()->addDays(4));
        // between cron runs the plan already reads as waiting
        $this->getJson(self::API . "/subscriptions/{$sub['id']}")->assertJsonPath('data.status', 'awaiting_unfreeze');
        $this->artisan('app:expire-operations')->assertSuccessful();
        $this->assertSame('awaiting_unfreeze', \App\Models\SubscriptionFreeze::first()->status->value);
        $this->getJson(self::API . "/subscriptions/{$sub['id']}")->assertJsonPath('data.status', 'awaiting_unfreeze')
            ->assertJsonPath('data.freeze.fee', 18);
        $this->postJson(self::API . "/subscriptions/{$sub['id']}/check-in")->assertStatus(422);
        $this->postJson(self::API . "/subscriptions/{$sub['id']}/sell", ['asking_price' => 300])->assertStatus(409);

        $this->postJson(self::API . "/subscriptions/{$sub['id']}/unfreeze")->assertOk()
            ->assertJsonPath('message', 'Go to the gym and pay EGP 18 to unfreeze your plan.');
        Sanctum::actingAs($this->reception);
        $request = $this->getJson(self::API . "/owner/requests?gym_id={$gym->id}&type=unfreeze")->json('data.data.0');
        $this->getJson(self::API . "/owner/requests/{$request['id']}")->assertJsonPath('data.freeze.ends_early', false)
            ->assertJsonPath('data.freeze.unused_days', 0);
        $this->postJson(self::API . "/owner/requests/{$request['id']}/confirm")->assertOk();

        $this->assertSame('completed', \App\Models\SubscriptionFreeze::first()->status->value);
        $this->assertEquals($endsAt, Subscription::find($sub['id'])->ends_at);
        Sanctum::actingAs($this->trainee);
        $this->getJson(self::API . "/subscriptions/{$sub['id']}")->assertJsonPath('data.status', 'active');
        $this->postJson(self::API . "/subscriptions/{$sub['id']}/check-in")->assertOk();
    }

    /**
     * Client change request 2026-12, step 3: "check in today" on an active plan — once per day
     * (gyms' time zone, also under a double request), only while active; the owner sees the counter.
     */
    public function test_plan_daily_check_in_counter(): void
    {
        $gym = $this->approvedGym();

        Sanctum::actingAs($this->trainee);
        $booking = $this->book($this->monthlyId)->assertCreated()->json('data');
        $plan = $this->getJson(self::API . '/subscriptions')->assertJsonPath('data.0.check_in_days', 0)
            ->assertJsonPath('data.0.checked_in_today', false)->json('data.0');

        // waiting for activation
        $this->postJson(self::API . "/subscriptions/{$plan['id']}/check-in")->assertStatus(422)
            ->assertJsonPath('code', 'plan_not_active')->assertJsonValidationErrors('subscription');

        Sanctum::actingAs($this->reception);
        $this->postJson(self::API . "/owner/reception/{$booking['id']}/confirm", ['gym_id' => $gym->id, 'amount_received' => 600])->assertOk();
        Sanctum::actingAs($this->trainee);
        $this->postJson(self::API . "/bookings/{$booking['id']}/approve-cash")->assertOk();

        $this->postJson(self::API . "/subscriptions/{$plan['id']}/check-in")->assertOk()
            ->assertJsonPath('data.check_in_days', 1)->assertJsonPath('data.checked_in_today', true);
        $this->postJson(self::API . "/subscriptions/{$plan['id']}/check-in")->assertStatus(409)
            ->assertJsonPath('code', 'already_checked_in_today');
        // a race past the first check still meets the unique key
        $this->expectsDatabaseUniqueKey($plan['id']);

        // the next day (gyms' time zone) counts again; the day after midnight UTC+2 is a new day
        Carbon::setTestNow(Carbon::parse('2026-11-21 22:30:00', 'UTC'));   // 00:30 on the 22nd in Cairo
        $this->getJson(self::API . "/subscriptions/{$plan['id']}")->assertJsonPath('data.checked_in_today', false);
        $this->postJson(self::API . "/subscriptions/{$plan['id']}/check-in")->assertOk()->assertJsonPath('data.check_in_days', 2);

        // someone else's plan is not found
        Sanctum::actingAs(User::create(['name' => 'Other', 'email' => 'x@test.test', 'phone' => '+201000000099', 'password' => 'password', 'type' => UserTypeEnum::TRAINEE]));
        $this->postJson(self::API . "/subscriptions/{$plan['id']}/check-in")->assertNotFound();

        // the owner sees it at reception (read-only)
        Sanctum::actingAs($this->trainee);
        $visit = $this->book($this->dayPassId, '2026-11-22', 'peak')->assertCreated()->json('data');
        Sanctum::actingAs($this->reception);
        $this->postJson(self::API . '/owner/reception/check', ['gym_id' => $gym->id, 'code' => $visit['code']])
            ->assertOk()->assertJsonPath('data.plan_check_in_days', 2);

        // a frozen plan can't check in
        \App\Models\SubscriptionFreeze::create([
            'subscription_id' => $plan['id'], 'days' => 7, 'starts_at' => now()->subHour(), 'ends_at' => now()->addDays(7),
            'fee' => 42, 'status' => \App\Enums\FreezeStatusEnum::ACTIVE,
        ]);
        Carbon::setTestNow(now()->addDay());
        Sanctum::actingAs($this->trainee);
        $this->postJson(self::API . "/subscriptions/{$plan['id']}/check-in")->assertStatus(422)->assertJsonPath('code', 'plan_not_active');
    }

    private function expectsDatabaseUniqueKey(int $subscriptionId): void
    {
        $sub = Subscription::find($subscriptionId);
        try {
            \App\Models\SubscriptionCheckIn::create([
                'subscription_id' => $sub->id, 'trainee_id' => $sub->trainee_id, 'gym_id' => $sub->gym_id,
                'check_in_date'   => \App\Support\GymFacts::today(),
            ]);
            $this->fail('A second check-in on the same day was stored.');
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
            $this->assertSame(1, \App\Models\SubscriptionCheckIn::where('subscription_id', $sub->id)->count());
        }
    }

    /**
     * Client change request 2026-12, step 2: a plan is bought on any day, in any of its windows
     * (no today/tomorrow, window-ended or capacity rule), and waits for reception; a visit keeps
     * today/tomorrow, and reception checks the date only.
     */
    public function test_plan_bought_any_day_visit_keeps_its_day_and_reception_checks_date_only(): void
    {
        $gym = $this->approvedGym();
        // 12:30 in Cairo: the off-peak window (06:00-11:59) has ended today
        Carbon::setTestNow(Carbon::parse('2026-11-21 10:30:00', 'UTC'));

        Sanctum::actingAs($this->trainee);
        $this->postJson(self::API . '/bookings', ['gym_id' => $gym->id, 'service_id' => $this->dayPassId, 'window' => 'mid'])
            ->assertStatus(422)->assertJsonValidationErrors('date');
        $this->book($this->dayPassId, '2026-11-24', 'mid')->assertStatus(422)->assertJsonValidationErrors('date');
        $this->book($this->dayPassId, '2026-11-21', 'off_peak')->assertStatus(422)->assertJsonValidationErrors('window');
        $visit = $this->book($this->dayPassId, '2026-11-21', 'mid')->assertCreated()->json('data');

        // the plan's windows always have room, whatever the date
        $this->getJson(self::API . "/gyms/{$gym->id}/services/{$this->monthlyId}/availability")
            ->assertOk()->assertJsonPath('data.0.spots_left', 999);
        // any date sent is ignored: a plan is dated the day it is bought; an ended window is fine
        $plan = $this->book($this->monthlyId, '2026-12-25', 'off_peak')->assertCreated()
            ->assertJsonPath('data.date', '2026-11-21')->assertJsonPath('data.window', 'off_peak')->json('data');

        // next day: the visit expired, the plan's purchase still waits for reception
        Carbon::setTestNow(Carbon::parse('2026-11-23 08:00:00', 'UTC'));
        $this->artisan('app:expire-operations')->assertSuccessful();
        $this->assertSame('expired', \App\Models\Booking::find($visit['id'])->status->value);
        $this->assertSame('booked', \App\Models\Booking::find($plan['id'])->status->value);

        Sanctum::actingAs($this->owner);
        $this->getJson(self::API . "/owner/requests?gym_id={$gym->id}&type=booking")->assertOk()
            ->assertJsonPath('data.total', 1)->assertJsonPath('data.data.0.reference', 'BK-' . $plan['id'])
            ->assertJsonPath('data.data.0.window', 'off_peak');

        // reception: the date only, never the time of day (now is outside the off-peak window)
        Sanctum::actingAs($this->reception);
        $this->postJson(self::API . '/owner/reception/check', ['gym_id' => $gym->id, 'code' => $plan['code']])->assertOk()
            ->assertJsonPath('data.is_valid', true)->assertJsonPath('data.window', 'off_peak');
        $this->postJson(self::API . '/owner/reception/check', ['gym_id' => $gym->id, 'code' => $visit['code']])->assertOk()
            ->assertJsonPath('data.is_valid', false);
        $this->postJson(self::API . "/owner/reception/{$plan['id']}/confirm", ['gym_id' => $gym->id, 'amount_received' => 600])->assertOk();
    }

    public function test_negotiation_accept_books_decline_and_max_attempts(): void
    {
        $gym = $this->approvedGym();
        Sanctum::actingAs($this->trainee);
        $payload = ['gym_id' => $gym->id, 'service_id' => $this->dayPassId, 'window' => 'off_peak', 'date' => '2026-11-21'];

        $this->postJson(self::API . '/negotiations', $payload + ['offered_price' => 40])->assertOk()
            ->assertJsonPath('data.result', 'declined')->assertJsonPath('data.attempts_left', 2)->assertJsonPath('data.booking_id', null);
        $this->postJson(self::API . '/negotiations', $payload + ['offered_price' => 70])->assertStatus(422)->assertJsonValidationErrors('offered_price');
        $this->postJson(self::API . '/negotiations', $payload + ['offered_price' => 55])->assertOk()
            ->assertJsonPath('data.result', 'accepted')->assertJsonPath('data.booking.amount', 55)
            ->assertJsonPath('data.message', 'Accepted! Booked for you only at EGP 55.');
        $this->postJson(self::API . '/negotiations', $payload + ['offered_price' => 45])->assertOk()->assertJsonPath('data.attempts_left', 0);
        $this->postJson(self::API . '/negotiations', $payload + ['offered_price' => 45])->assertStatus(409);
        $this->getJson(self::API . "/gyms/{$gym->id}/negotiation")->assertExactJson(['data' => ['attempts_left' => 0, 'attempts_max' => 3]]);

        Sanctum::actingAs($this->owner);
        $this->getJson(self::API . "/owner/gyms/{$gym->id}/negotiation/stats")->assertJsonPath('data.offers_this_month', 3)->assertJsonPath('data.accepted_this_month', 1);
        $this->putJson(self::API . "/owner/gyms/{$gym->id}/negotiation", ['services' => [['id' => $this->dayPassId, 'negotiation_enabled' => true, 'min_accepted_price' => 500]]])
            ->assertStatus(422)->assertJsonValidationErrors("services.{$this->dayPassId}.min_accepted_price");
        $this->putJson(self::API . "/owner/gyms/{$gym->id}/negotiation", ['services' => [['id' => $this->dayPassId, 'negotiation_enabled' => false, 'min_accepted_price' => null]]])
            ->assertOk()->assertJsonCount(3, 'data.services');
    }

    public function test_gym_close_blocks_booking_and_extends_subscriptions(): void
    {
        $gym = $this->approvedGym();
        $subscription = Subscription::create([
            'trainee_id' => $this->trainee->id, 'gym_id' => $gym->id, 'subscription_plan_id' => $this->monthlyId,
            'type' => 'monthly', 'duration_days' => 30, 'tier' => 'off_peak', 'window_starts_at' => '06:00', 'window_ends_at' => '11:59',
            'price' => 600, 'status' => 'active', 'starts_at' => now(), 'ends_at' => now()->addDays(30),
        ]);
        $end = $subscription->ends_at->copy();

        Sanctum::actingAs($this->owner);
        $this->patchJson(self::API . "/owner/gyms/{$gym->id}/status", ['is_open' => 'maybe'])->assertStatus(422)->assertJsonValidationErrors('is_open');
        $this->patchJson(self::API . "/owner/gyms/{$gym->id}/status", ['is_open' => false])->assertOk()->assertJsonPath('data.is_open', false)
            ->assertJsonPath('message', 'The gym is closed — active plans are frozen for free.');

        Sanctum::actingAs($this->trainee);
        $this->book($this->dayPassId)->assertStatus(409)->assertJsonPath('message', 'This gym is closed right now.');

        Carbon::setTestNow(now()->addDays(3));
        Sanctum::actingAs($this->owner);
        $this->patchJson(self::API . "/owner/gyms/{$gym->id}/status", ['is_open' => true])->assertOk();

        $this->assertTrue($end->copy()->addDays(3)->equalTo($subscription->fresh()->ends_at));
        $this->assertFalse($subscription->fresh()->freeze_used);
    }

    private function planToSell(int $daysLeft = 15): Subscription
    {
        return Subscription::create([
            'trainee_id' => $this->trainee->id, 'gym_id' => Gym::first()->id, 'subscription_plan_id' => $this->monthlyId,
            'type' => 'monthly', 'duration_days' => 30, 'tier' => 'off_peak', 'window_starts_at' => '06:00', 'window_ends_at' => '11:59',
            'price' => 600, 'status' => 'active', 'starts_at' => now()->subDays(30 - $daysLeft), 'ends_at' => now()->addDays($daysLeft),
        ]);
    }

    /**
     * Client change request 2026-12, step 7: Renew only in the plan's last renewal_window_days
     * (0 ≤ days left ≤ 3 by default); never after it expired (book again from the gym page).
     */
    public function test_renewal_only_in_the_last_days(): void
    {
        $this->approvedGym();
        Carbon::setTestNow(Carbon::parse('2026-12-20 10:00:00', 'UTC'));   // 12:00 Cairo
        $plan = $this->planToSell(10);
        Sanctum::actingAs($this->trainee);

        $this->getJson(self::API . '/app-configs')->assertJsonPath('data.renewal_window_days', 3);
        // 10 days left: no Renew, and the API refuses
        $this->getJson(self::API . "/subscriptions/{$plan->id}")->assertJsonPath('data.can_renew', false)
            ->assertJsonPath('data.renew_opens_on', '2026-12-27');
        $this->postJson(self::API . "/subscriptions/{$plan->id}/renew")->assertStatus(422)
            ->assertJsonPath('code', 'renewal_window_closed')->assertJsonPath('message', 'You can renew in the last 3 days of your plan.');

        // 3 days left: Renew
        Carbon::setTestNow(now()->addDays(7));
        $this->getJson(self::API . "/subscriptions/{$plan->id}")->assertJsonPath('data.can_renew', true);
        $this->postJson(self::API . "/subscriptions/{$plan->id}/renew")->assertOk();
        $this->postJson(self::API . "/subscriptions/{$plan->id}/renew")->assertStatus(409);

        // the last day still counts (0 days left)
        $other = $this->planToSell(0);
        $other->update(['ends_at' => now()->addHours(5)]);
        $this->getJson(self::API . "/subscriptions/{$other->id}")->assertJsonPath('data.can_renew', true);

        // expired: no renew
        Carbon::setTestNow(now()->addDay());
        $this->getJson(self::API . "/subscriptions/{$other->id}")->assertJsonPath('data.can_renew', false);
        $this->postJson(self::API . "/subscriptions/{$other->id}/renew")->assertStatus(422);

        // the admin widens the window
        app(\App\Services\SettingService::class)->set(['renewal_window_days' => 15]);
        $third = $this->planToSell(10);
        $this->getJson(self::API . "/subscriptions/{$third->id}")->assertJsonPath('data.can_renew', true);
    }

    /**
     * Client change request 2026-12, step 6: the resale is activated at the gym like a booking. The
     * fees come from the dashboard; GODGY's cut is its own rate, from the gym's package only.
     */
    public function test_resale_activates_like_a_booking_with_dashboard_fees(): void
    {
        $gym = $this->approvedGym();
        app(\App\Services\SettingService::class)->set(['sale_platform_rate' => 10]);
        $buyer = User::create(['name' => 'Buyer', 'email' => 'b@test.test', 'password' => 'password', 'type' => UserTypeEnum::TRAINEE]);
        $subscription = $this->planToSell();

        Sanctum::actingAs($this->trainee);
        $this->postJson(self::API . "/subscriptions/{$subscription->id}/sell", ['asking_price' => 700])->assertStatus(422)->assertJsonValidationErrors('asking_price');
        $listingId = $this->postJson(self::API . "/subscriptions/{$subscription->id}/sell", ['asking_price' => 300])->assertOk()
            ->assertJsonPath('data.subscription.status', 'listed_for_sale')->json('data.listing_id');
        $this->postJson(self::API . "/market/listings/{$listingId}/trial")->assertStatus(409);
        // the seller sees the fee the gym keeps: 3 % of 300 = 9
        $this->getJson(self::API . "/market/listings/{$listingId}")->assertJsonPath('data.seller_fee', 9)->assertJsonPath('data.seller_gets', 291);
        $this->getJson(self::API . '/app-configs')->assertJsonPath('data.resale_seller_fee_rate', 0.03)
            ->assertJsonPath('data.resale_platform_rate', 0.1)->assertJsonPath('data.resale_buyer_fee_rate', 0.05);

        Sanctum::actingAs($buyer);
        $this->getJson(self::API . '/market/listings')->assertJsonPath('data.data.0.total', 315)->assertJsonPath('data.data.0.is_mine', false)
            ->assertJsonPath('data.data.0.seller_fee', null);
        $this->deleteJson(self::API . "/market/listings/{$listingId}")->assertForbidden();
        $this->postJson(self::API . "/market/listings/{$listingId}/trial")->assertCreated();
        $this->postJson(self::API . "/market/listings/{$listingId}/negotiate", ['offered_price' => 200])->assertOk()->assertJsonPath('data.result', 'declined')
            ->assertJsonPath('data.purchase', null);

        // accepted at 280: the buyer pays 280 + 5 % = 294 at the gym — an activation pass, also in Bookings
        $purchase = $this->postJson(self::API . "/market/listings/{$listingId}/negotiate", ['offered_price' => 280])->assertOk()
            ->assertJsonPath('data.result', 'accepted')->assertJsonPath('data.purchase.total', 294)->assertJsonPath('data.purchase.buyer_fee', 14)
            ->assertJsonPath('data.purchase.paid', false)->json('data.purchase');
        $this->getJson(self::API . "/market/listings/{$listingId}")->assertJsonPath('data.status', 'reserved')
            ->assertJsonPath('data.purchase.code', $purchase['code']);
        $this->getJson(self::API . '/bookings?tab=upcoming')->assertJsonFragment(['id' => $purchase['booking_id'], 'kind' => 'resale', 'amount' => 294]);
        // the buyer keeps a bell-only receipt with the code; it opens that booking
        $notice = $buyer->notifications()->where('data->type', 'listing_reserved')->get();
        $this->assertCount(1, $notice);
        $notice = $notice->first()->data;
        $this->assertSame('/trainee/bookings', $notice['deep_link']);
        $this->assertSame($purchase['booking_id'], $notice['data']['booking_id']);
        $this->assertSame($listingId, $notice['data']['listing_id']);
        foreach (['ar', 'en'] as $lang) {
            $this->assertStringContainsString((string) $purchase['code'], $notice["body_$lang"]);
            $this->assertStringContainsString('294', $notice["body_$lang"]);
        }
        $this->assertFalse(config('notifications.types.listing_reserved_buyer.push'));

        // the gym's card: buyer pays 294, seller gets 272, gym keeps 14 + 8, GODGY takes 10 % of 280 = 28 from the package
        Sanctum::actingAs($this->reception);
        $req = $this->getJson(self::API . "/owner/requests?gym_id={$gym->id}&type=resale")->assertJsonPath('data.data.0.amount', 294)->json('data.data.0');
        $this->getJson(self::API . "/owner/requests/{$req['id']}")->assertJsonPath('data.resale.flow', 'booking')
            ->assertJsonPath('data.resale.stage', 'awaiting_cash')->assertJsonPath('data.resale.buyer_pays', 294)
            ->assertJsonPath('data.resale.seller_gets', 272)->assertJsonPath('data.resale.gym_share', 22)
            ->assertJsonPath('data.resale.platform_fee', 28)->assertJsonPath('data.resale.admin_share', 28);
        $this->postJson(self::API . "/owner/requests/{$req['id']}/advance")->assertStatus(422);

        // reception checks the buyer's code like a booking
        $this->postJson(self::API . '/owner/reception/check', ['gym_id' => $gym->id, 'code' => $purchase['code']])->assertOk()
            ->assertJsonPath('data.is_valid', true)->assertJsonPath('data.kind', 'resale')->assertJsonPath('data.cash_to_collect', 294)
            ->assertJsonPath('data.commission', 28)->assertJsonPath('data.resale.seller_gets', 272)->assertJsonPath('data.add_ons', []);

        // a balance that can't cover the platform fee blocks the activation
        $wallet = app(WalletService::class)->walletOf($this->owner);
        $balance = (float) $wallet->balance;
        $wallet->update(['balance' => 10]);
        $this->postJson(self::API . "/owner/reception/{$purchase['booking_id']}/confirm", ['gym_id' => $gym->id, 'amount_received' => 294])->assertStatus(402);
        $wallet->update(['balance' => $balance]);

        $this->postJson(self::API . "/owner/reception/{$purchase['booking_id']}/confirm", ['gym_id' => $gym->id, 'amount_received' => 294])
            ->assertOk()->assertJsonPath('data.commission', 28);
        $this->assertEquals($balance - 28, $this->balance());
        $this->assertTrue(\App\Models\PlatformTransaction::where('type', 'sale')->where('amount', 28)->exists());
        $this->getJson(self::API . "/owner/requests/{$req['id']}")->assertJsonPath('data.resale.stage', 'awaiting_buyer');
        $this->postJson(self::API . "/owner/requests/{$req['id']}/confirm")->assertStatus(409);
        $this->postJson(self::API . "/owner/requests/{$req['id']}/reject")->assertStatus(409);

        // the buyer approves the amount: the plan moves to them
        Sanctum::actingAs($buyer);
        $this->getJson(self::API . "/market/listings/{$listingId}")->assertJsonPath('data.purchase.paid', true);
        $this->postJson(self::API . "/bookings/{$purchase['booking_id']}/approve-cash")->assertOk();
        $this->assertEquals('sold', $subscription->fresh()->status->value);
        $this->getJson(self::API . '/subscriptions')->assertJsonPath('data.0.status', 'active')
            ->assertJsonPath('data.0.ends_at', \App\Support\ApiFormat::timestamp($subscription->ends_at));

        // the seller collects 272 at the gym; the gym says it handed it over, then the seller confirms
        Sanctum::actingAs($this->trainee);
        $this->postJson(self::API . "/market/listings/{$listingId}/payout/confirm")->assertStatus(409);
        $this->getJson(self::API . '/market/listings?mine=1')->assertJsonPath('data.data.0.status', 'sold')
            ->assertJsonPath('data.data.0.seller_payout_pending', true)->assertJsonPath('data.data.0.seller_gets', 272)
            ->assertJsonPath('data.data.0.payout.status', 'to_pay')->assertJsonPath('data.data.0.payout.amount', 272);
        Sanctum::actingAs($this->reception);
        $this->getJson(self::API . "/owner/payouts?gym_id={$gym->id}")->assertOk()->assertJsonCount(1, 'data.payouts')
            ->assertJsonPath('data.payouts.0.status', 'to_pay')->assertJsonPath('data.payouts.0.request_id', $req['id'])
            ->assertJsonPath('data.payouts.0.amount', 272)->assertJsonPath('data.payouts.0.seller_name', 'Trainee Person');
        $this->getJson(self::API . "/owner/requests/{$req['id']}")->assertJsonPath('data.resale.stage', 'awaiting_seller_payout');
        $this->postJson(self::API . "/owner/requests/{$req['id']}/confirm")->assertOk()->assertJsonPath('message', 'EGP 272 handed to the seller — waiting for them to confirm.');
        $this->postJson(self::API . "/owner/requests/{$req['id']}/confirm")->assertStatus(409);
        Sanctum::actingAs($this->trainee);
        $this->getJson(self::API . '/market/listings?mine=1&payout=open')->assertJsonPath('data.data.0.seller_payout_pending', false)
            ->assertJsonPath('data.data.0.payout.status', 'awaiting_seller');
        // only the seller answers; twice is fine
        Sanctum::actingAs($buyer);
        $this->postJson(self::API . "/market/listings/{$listingId}/payout/confirm")->assertNotFound();
        $this->getJson(self::API . "/market/listings/{$listingId}")->assertJsonPath('data.payout', null);
        Sanctum::actingAs($this->trainee);
        $this->postJson(self::API . "/market/listings/{$listingId}/payout/confirm")->assertOk()->assertJsonPath('data.payout.status', 'received');
        $this->postJson(self::API . "/market/listings/{$listingId}/payout/confirm")->assertOk();
        $this->postJson(self::API . "/market/listings/{$listingId}/payout/report")->assertStatus(409);
        $this->getJson(self::API . '/market/listings?mine=1&payout=open')->assertJsonCount(0, 'data.data');
        Sanctum::actingAs($this->reception);
        $this->getJson(self::API . "/owner/payouts?gym_id={$gym->id}")->assertJsonCount(0, 'data.payouts');
        // the platform fee was the only debit
        $this->assertEquals($balance - 28, $this->balance());
    }

    /** A resold plan whose money the gym still has to hand over (280 − 3 % = 272). */
    private function soldPlan(Gym $gym): \App\Models\SubscriptionSale
    {
        $buyer = User::create(['name' => 'Buyer', 'email' => 'b@test.test', 'password' => 'password', 'type' => UserTypeEnum::TRAINEE]);
        $plan  = $this->planToSell();
        Sanctum::actingAs($this->trainee);
        $id = $this->postJson(self::API . "/subscriptions/{$plan->id}/sell", ['asking_price' => 280])->assertOk()->json('data.listing_id');
        Sanctum::actingAs($buyer);
        $booking = $this->postJson(self::API . "/market/listings/{$id}/negotiate", ['offered_price' => 280])->assertOk()->json('data.purchase.booking_id');
        Sanctum::actingAs($this->reception);
        $this->postJson(self::API . "/owner/reception/{$booking}/confirm", ['gym_id' => $gym->id, 'amount_received' => 294])->assertOk();
        Sanctum::actingAs($buyer);
        $this->postJson(self::API . "/bookings/{$booking}/approve-cash")->assertOk();

        return \App\Models\SubscriptionSale::findOrFail($id);
    }

    private function handOver(Gym $gym): void
    {
        Sanctum::actingAs($this->reception);
        $id = $this->getJson(self::API . "/owner/payouts?gym_id={$gym->id}")->assertOk()->json('data.payouts.0.request_id');
        $this->postJson(self::API . "/owner/requests/{$id}/confirm")->assertOk();
    }

    /**
     * The seller says they weren't paid: the gym and the admin hear it, the admin sends it back to the
     * gym, which pays and marks it again; then the seller confirms.
     */
    public function test_seller_reports_a_missing_payout_and_the_admin_settles_it(): void
    {
        $gym  = $this->approvedGym();
        $sale = $this->soldPlan($gym);
        $url  = self::API . "/market/listings/{$sale->id}/payout";
        $type = fn (User $u, string $t) => $u->notifications()->where('data->type', $t)->count();

        $this->handOver($gym);
        $this->assertSame(1, $type($this->trainee, 'resale_payout_confirm'));
        $this->assertNull($sale->fresh()->seller_confirmed_at);

        Sanctum::actingAs($this->trainee);
        $this->postJson("$url/report", ['reason' => 'Nobody paid me'])->assertOk()->assertJsonPath('data.payout.status', 'disputed');
        $this->postJson("$url/report")->assertOk();
        $this->assertSame(1, $type($this->owner, 'resale_payout_disputed'));
        $item = \App\Models\AdminNotification::where('type', 'resale_payout_disputed')->sole();
        $this->assertNull($item->handled_at);
        Sanctum::actingAs($this->reception);
        $this->getJson(self::API . "/owner/payouts?gym_id={$gym->id}")->assertJsonPath('data.payouts.0.status', 'disputed')
            ->assertJsonPath('data.payouts.0.dispute_reason', 'Nobody paid me')->assertJsonPath('data.payouts.0.request_id', null);

        // not paid: back to the gym with a pending request
        Carbon::setTestNow(now()->addHour());
        app(\App\Services\SellerPayoutService::class)->settle($sale, $this->admin, false);
        $this->assertNotNull($item->fresh()->handled_at);
        $this->assertSame('to_pay', $sale->fresh()->payoutStatus()->value);
        $this->assertSame(1, $type($this->trainee, 'resale_payout_settled'));
        $this->assertSame(1, $type($this->owner, 'resale_payout_settled'));

        // the gym pays and marks it: the seller is asked again, and can report again
        $this->handOver($gym);
        $this->assertSame(2, $type($this->trainee, 'resale_payout_confirm'));
        Sanctum::actingAs($this->trainee);
        $this->postJson("$url/report")->assertOk()->assertJsonPath('data.payout.status', 'disputed');
        $this->assertSame(2, \App\Models\AdminNotification::where('type', 'resale_payout_disputed')->count());

        // got it in the end: the seller closes their own report
        $this->postJson("$url/confirm")->assertOk()->assertJsonPath('data.payout.status', 'received');
        $this->assertSame(0, \App\Models\AdminNotification::where('type', 'resale_payout_disputed')->whereNull('handled_at')->count());
        $this->assertSame(1, $type($this->owner, 'resale_payout_received'));
        $this->assertThrows(fn () => app(\App\Services\SellerPayoutService::class)->settle($sale, $this->admin, true), \App\Exceptions\BusinessException::class);
    }

    /**
     * An admin settles a disputed amount: with what was really paid (commission on it, the plan starts),
     * or as nothing paid (cancelled, nothing taken).
     */
    public function test_admin_settles_a_disputed_amount(): void
    {
        $gym      = $this->approvedGym();
        $payments = app(\App\Services\CashPaymentService::class);
        $before   = $this->balance();
        $told     = fn (User $u) => $u->notifications()->where('data->type', 'dispute_resolved')->count();
        $dispute  = function (int $serviceId, int $cash) use ($gym) {
            Sanctum::actingAs($this->trainee);
            $id = $this->book($serviceId)->assertCreated()->json('data.id');
            Sanctum::actingAs($this->reception);
            $this->postJson(self::API . "/owner/reception/{$id}/confirm", ['gym_id' => $gym->id, 'amount_received' => $cash])->assertOk();
            Sanctum::actingAs($this->trainee);
            $this->postJson(self::API . "/bookings/{$id}/dispute", ['reason' => 'wrong'])->assertOk()->assertJsonPath('data.settled_amount', null);

            return \App\Models\Booking::findOrFail($id);
        };

        // a plan: 600 recorded, 500 really paid: it starts, and the commission is on 500
        $plan = $dispute($this->monthlyId, 600);
        $this->assertEquals($before, $this->balance());
        Sanctum::actingAs($this->admin);
        $payments->settleDispute($plan, $this->admin, 500);
        Sanctum::actingAs($this->trainee);
        $this->assertEquals($before - 50, $this->balance());
        $this->assertSame('active', $plan->fresh()->subscription->status->value);
        $this->getJson(self::API . "/bookings/{$plan->id}")->assertJsonPath('data.status', 'completed')->assertJsonPath('data.settled_amount', 500);
        $this->assertSame(1, $told($this->trainee));
        $this->assertSame(1, $told($this->owner));
        $this->assertSame(0, \App\Models\AdminNotification::where('type', 'cash_disputed')->whereNull('handled_at')->count());
        $this->assertEquals(50, \App\Models\PlatformTransaction::where('reference_type', $plan->payments->first()->getMorphClass())->sum('amount'));

        // settled once only
        try {
            $payments->settleDispute($plan, $this->admin, 0);
            $this->fail('A settled dispute was settled again.');
        } catch (\App\Exceptions\BusinessException $e) {
            $this->assertSame(409, $e->status);
        }
        $this->assertEquals($before - 50, $this->balance());

        // a visit nobody paid for: cancelled, nothing taken
        $visit = $dispute($this->dayPassId, 60);
        $payments->settleDispute($visit, $this->admin, 0);
        $this->assertSame('cancelled', $visit->fresh()->status->value);
        $this->assertEquals($before - 50, $this->balance());
    }

    /** A disputed resale: only its full total moves the plan; not paid puts the listing back. */
    public function test_admin_settles_a_disputed_resale(): void
    {
        $gym      = $this->approvedGym();
        $payments = app(\App\Services\CashPaymentService::class);
        $buyer    = User::create(['name' => 'Buyer', 'email' => 'b@test.test', 'password' => 'password', 'type' => UserTypeEnum::TRAINEE]);
        $plan     = $this->planToSell();
        Sanctum::actingAs($this->trainee);
        $id = $this->postJson(self::API . "/subscriptions/{$plan->id}/sell", ['asking_price' => 280])->assertOk()->json('data.listing_id');
        $dispute = function () use ($gym, $buyer, $id) {
            Sanctum::actingAs($buyer);
            $booking = $this->postJson(self::API . "/market/listings/{$id}/negotiate", ['offered_price' => 280])->assertOk()->json('data.purchase.booking_id');
            Sanctum::actingAs($this->reception);
            $this->postJson(self::API . "/owner/reception/{$booking}/confirm", ['gym_id' => $gym->id, 'amount_received' => 294])->assertOk();
            Sanctum::actingAs($buyer);
            $this->postJson(self::API . "/bookings/{$booking}/dispute")->assertOk();

            return \App\Models\Booking::findOrFail($booking);
        };
        $balance = $this->balance();

        $first = $dispute();
        try {
            $payments->settleDispute($first, $this->admin, 200);
            $this->fail('A resale was settled with part of its total.');
        } catch (\App\Exceptions\BusinessException $e) {
            $this->assertSame(422, $e->status);
        }
        $this->assertSame('disputed', $first->fresh()->status->value);
        $payments->settleDispute($first, $this->admin, 0);
        $sale = \App\Models\SubscriptionSale::findOrFail($id);
        $this->assertSame('listed', $sale->status->value);
        $this->assertNull($sale->buyer_id);
        $this->assertSame('cancelled', $first->fresh()->status->value);
        $this->assertEquals($balance, $this->balance());

        $second = $dispute();
        $payments->settleDispute($second, $this->admin, 294);
        $this->assertSame('completed', $sale->fresh()->status->value);
        $this->assertSame('to_pay', $sale->fresh()->payoutStatus()->value);
        $this->assertSame(1, Subscription::where('trainee_id', $buyer->id)->where('status', 'active')->count());
        $this->assertEquals($balance - 14, $this->balance());   // 5% of 280
    }

    /** A seller who got part of their money says how much; the gym then owes the rest. */
    public function test_seller_reports_a_partial_payout(): void
    {
        $gym  = $this->approvedGym();
        $sale = $this->soldPlan($gym);
        $url  = self::API . "/market/listings/{$sale->id}/payout";
        $net  = (int) round($sale->sellerNet());
        $this->handOver($gym);

        Sanctum::actingAs($this->trainee);
        $this->postJson("$url/report", ['received_amount' => $net])->assertStatus(422)->assertJsonValidationErrors('received_amount');
        $this->postJson("$url/report", ['received_amount' => 0])->assertStatus(422);
        $this->postJson("$url/report", ['reason' => 'Less', 'received_amount' => 100])->assertOk()
            ->assertJsonPath('data.payout.amount', $net)->assertJsonPath('data.payout.received_amount', 100);
        $this->assertStringContainsString('100', $this->owner->notifications()->where('data->type', 'resale_payout_disputed')->first()->data['body_en']);

        app(\App\Services\SellerPayoutService::class)->settle($sale, $this->admin, false);
        $this->assertStringContainsString((string) ($net - 100), $this->owner->notifications()->where('data->type', 'resale_payout_settled')->first()->data['body_en']);
        Sanctum::actingAs($this->reception);
        $this->getJson(self::API . "/owner/payouts?gym_id={$gym->id}")->assertJsonPath('data.payouts.0.received_amount', 100);
    }

    /**
     * The gym never marks the money as paid: the seller can report it already. The gym can still pay
     * and mark it; paid without marking it, the seller closes the sale themself.
     */
    public function test_seller_reports_a_gym_that_never_paid(): void
    {
        $gym  = $this->approvedGym();
        $sale = $this->soldPlan($gym);
        $url  = self::API . "/market/listings/{$sale->id}/payout";
        $open = fn () => \App\Models\AdminNotification::where('type', 'resale_payout_disputed')->whereNull('handled_at')->count();
        $payouts = app(\App\Services\SellerPayoutService::class);

        Sanctum::actingAs($this->trainee);
        $this->postJson("$url/report", ['reason' => 'They keep delaying'])->assertOk()->assertJsonPath('data.payout.status', 'disputed')
            ->assertJsonPath('data.payout.paid_at', null)->assertJsonPath('data.seller_payout_pending', true);
        $this->assertSame(1, $open());
        $this->assertSame(1, $this->owner->notifications()->where('data->type', 'resale_payout_disputed')->count());
        $this->assertSame(1, \App\Models\SubscriptionSale::payoutDisputed()->count());

        // the admin sends it back: the gym still has one pending request, and the seller can report again
        Carbon::setTestNow(now()->addHour());
        $payouts->settle($sale, $this->admin, false);
        $this->assertSame('to_pay', $sale->fresh()->payoutStatus()->value);
        $this->assertSame(1, \App\Models\GymRequest::pending()->where('requestable_id', $sale->id)->where('type', 'resale')->count());
        Carbon::setTestNow(now()->addHour());
        Sanctum::actingAs($this->trainee);
        $this->postJson("$url/report")->assertOk()->assertJsonPath('data.payout.status', 'disputed');
        $this->assertSame(1, $open());

        // the gym pays and marks it: the complaint ends, the seller is asked
        $this->handOver($gym);
        $this->assertSame('awaiting_seller', $sale->fresh()->payoutStatus()->value);
        $this->assertSame(0, $open());

        // complained again, sent back, complained, then paid by hand without the gym marking it
        Sanctum::actingAs($this->trainee);
        $this->postJson("$url/report")->assertOk();
        $payouts->settle($sale, $this->admin, false);
        $this->postJson("$url/report")->assertOk();
        $this->postJson("$url/confirm")->assertOk()->assertJsonPath('data.payout.status', 'received');
        $this->assertSame(0, \App\Models\GymRequest::pending()->where('requestable_id', $sale->id)->where('type', 'resale')->count());
        $this->postJson("$url/report")->assertStatus(409);
    }

    /**
     * An unanswered payout: the seller is reminded once a day, the admin hears after 3 days, and
     * nothing ever confirms it for the seller.
     */
    public function test_unanswered_payouts_are_reminded_never_confirmed(): void
    {
        $gym  = $this->approvedGym();
        $sale = $this->soldPlan($gym);
        $payouts = app(\App\Services\SellerPayoutService::class);
        $reminders = fn () => $this->trainee->notifications()->where('data->type', 'resale_payout_confirm')->count();
        $late = fn () => \App\Models\AdminNotification::where('type', 'resale_payout_late')->count();

        // the gym doesn't pay for 3 days: the admin hears once
        Carbon::setTestNow(now()->addDays(2));
        $payouts->remind(now()->toDateString());
        $this->assertSame(0, $late());
        Carbon::setTestNow(now()->addDay());
        $payouts->remind(now()->toDateString());
        Carbon::setTestNow(now()->addDay());
        $payouts->remind(now()->toDateString());
        $this->assertSame(1, $late());

        $this->handOver($gym);
        $this->assertSame(0, \App\Models\AdminNotification::whereNull('handled_at')->where('type', 'resale_payout_late')->count());
        $payouts->remind(now()->toDateString());
        $this->assertSame(1, $reminders());   // asked, not reminded the same day
        for ($day = 1; $day <= 10; $day++) {
            Carbon::setTestNow(now()->addDay());
            $payouts->remind(now()->toDateString());
            $payouts->remind(now()->toDateString());
        }
        $this->assertSame(11, $reminders());
        $this->assertSame(2, $late());
        $this->assertSame('awaiting_seller', $sale->fresh()->payoutStatus()->value);

        $payouts->settle($sale, $this->admin, true);
        $this->assertSame('received', $sale->fresh()->payoutStatus()->value);
    }

    /**
     * Step 6: the buyer cancelling the activation booking, the gym stopping it before the cash, and
     * the seller withdrawing all put the listing back (or off) the market with the booking cancelled.
     */
    public function test_trial_visit_is_a_free_booking_started_at_reception(): void
    {
        $gym = $this->approvedGym();
        $buyer = User::create(['name' => 'Buyer', 'email' => 'trial@test.test', 'password' => 'password', 'type' => UserTypeEnum::TRAINEE]);
        $subscription = $this->planToSell();

        Sanctum::actingAs($this->trainee);
        $listingId = $this->postJson(self::API . "/subscriptions/{$subscription->id}/sell", ['asking_price' => 300])->assertOk()->json('data.listing_id');

        // the trial card is a free booking in the buyer's current bookings
        Sanctum::actingAs($buyer);
        $pass = $this->postJson(self::API . "/market/listings/{$listingId}/trial")->assertCreated()->json('data');
        $booking = $this->getJson(self::API . '/bookings?scope=upcoming')->assertOk()
            ->assertJsonPath('data.data.0.kind', 'trial')->assertJsonPath('data.data.0.amount', 0)
            ->assertJsonPath('data.data.0.code', $pass['code'])->assertJsonPath('data.data.0.listing_id', $listingId)
            ->json('data.data.0');

        // and in the gym's new bookings
        Sanctum::actingAs($this->reception);
        $this->getJson(self::API . "/owner/requests?gym_id={$gym->id}&type=booking")->assertOk()
            ->assertJsonFragment(['trainee_name' => 'Buyer', 'amount' => 0]);

        // reception: the code or either QR — free, no commission, no extras
        $balance = $this->balance();
        $this->postJson(self::API . '/owner/reception/check', ['gym_id' => $gym->id, 'code' => $pass['code']])->assertOk()
            ->assertJsonPath('data.is_valid', true)->assertJsonPath('data.kind', 'trial')->assertJsonPath('data.booking_id', $booking['id'])
            ->assertJsonPath('data.cash_to_collect', 0)->assertJsonPath('data.commission', 0)->assertJsonPath('data.add_ons', []);
        $this->postJson(self::API . '/owner/reception/check', ['gym_id' => $gym->id, 'qr' => $pass['qr_payload']])->assertOk()
            ->assertJsonPath('data.booking_id', $booking['id']);

        $this->postJson(self::API . "/owner/reception/{$booking['id']}/confirm", ['gym_id' => $gym->id, 'amount_received' => 0])->assertOk()
            ->assertJsonPath('data.status', 'approved')->assertJsonPath('data.cash_received', 0)->assertJsonPath('data.trial_id', fn ($v) => $v > 0);
        // a repeat answers the same; nothing left the package; the row left the new bookings
        $this->postJson(self::API . "/owner/reception/{$booking['id']}/confirm", ['gym_id' => $gym->id, 'amount_received' => 0])->assertOk();
        $this->assertEqualsWithDelta($balance, $this->balance(), 0.001);
        $this->getJson(self::API . "/owner/requests?gym_id={$gym->id}&type=booking")->assertJsonMissing(['trainee_name' => 'Buyer']);
        $this->postJson(self::API . '/owner/reception/check', ['gym_id' => $gym->id, 'code' => $pass['code']])->assertOk()
            ->assertJsonPath('data.is_valid', false);
        $this->assertNotNull(\App\Models\ResaleTrial::where('code', $pass['code'])->value('used_at'));

        Sanctum::actingAs($buyer);
        $this->getJson(self::API . '/bookings?scope=past')->assertJsonPath('data.data.0.kind', 'trial')->assertJsonPath('data.data.0.status', 'completed');
    }

    public function test_trial_typed_in_the_orders_tab_and_dropped_when_the_plan_leaves_the_market(): void
    {
        $gym = $this->approvedGym();
        $buyer = User::create(['name' => 'Buyer', 'email' => 'trial2@test.test', 'password' => 'password', 'type' => UserTypeEnum::TRAINEE]);
        $other = User::create(['name' => 'Other', 'email' => 'trial3@test.test', 'password' => 'password', 'type' => UserTypeEnum::TRAINEE]);
        $subscription = $this->planToSell();

        Sanctum::actingAs($this->trainee);
        $listingId = $this->postJson(self::API . "/subscriptions/{$subscription->id}/sell", ['asking_price' => 300])->assertOk()->json('data.listing_id');
        Sanctum::actingAs($buyer);
        $pass = $this->postJson(self::API . "/market/listings/{$listingId}/trial")->assertCreated()->json('data');
        Sanctum::actingAs($other);
        $otherPass = $this->postJson(self::API . "/market/listings/{$listingId}/trial")->assertCreated()->json('data');

        // the Orders tab: the digits of the code start it
        Sanctum::actingAs($this->reception);
        $row = collect($this->getJson(self::API . "/owner/requests?gym_id={$gym->id}&type=booking")->json('data.data'))
            ->firstWhere('trainee_name', 'Buyer');
        $this->postJson(self::API . "/owner/requests/{$row['id']}/confirm", ['code' => '000000'])->assertStatus(422);
        $this->assertMatchesRegularExpression('/^\d{4}$/', $pass['code']);
        $this->postJson(self::API . "/owner/requests/{$row['id']}/confirm", ['code' => $pass['code']])->assertOk();

        // withdrawn: the other trial is cancelled and leaves the gym's list
        Sanctum::actingAs($this->trainee);
        $this->deleteJson(self::API . "/market/listings/{$listingId}")->assertOk();
        Sanctum::actingAs($this->reception);
        $this->getJson(self::API . "/owner/requests?gym_id={$gym->id}&type=booking")->assertJsonMissing(['trainee_name' => 'Other']);
        $this->postJson(self::API . '/owner/reception/check', ['gym_id' => $gym->id, 'code' => $otherPass['code']])->assertOk()
            ->assertJsonPath('data.is_valid', false);
    }

    public function test_resale_reservation_released_by_buyer_gym_or_seller(): void
    {
        $gym = $this->approvedGym();
        $buyer = User::create(['name' => 'Buyer', 'email' => 'b@test.test', 'password' => 'password', 'type' => UserTypeEnum::TRAINEE]);
        $subscription = $this->planToSell();
        Sanctum::actingAs($this->trainee);
        $listingId = $this->postJson(self::API . "/subscriptions/{$subscription->id}/sell", ['asking_price' => 300])->json('data.listing_id');

        $reserve = function () use ($buyer, $listingId) {
            Sanctum::actingAs($buyer);
            return $this->postJson(self::API . "/market/listings/{$listingId}/negotiate", ['offered_price' => 300])
                ->assertJsonPath('data.result', 'accepted')->json('data.purchase.booking_id');
        };

        // the buyer cancels: back on the market
        $booking = $reserve();
        $this->postJson(self::API . "/bookings/{$booking}/cancel")->assertOk();
        $this->getJson(self::API . "/market/listings/{$listingId}")->assertJsonPath('data.status', 'active')->assertJsonPath('data.purchase', null);

        // the gym stops it before the cash: back on the market, the booking cancelled
        $booking = $reserve();
        Sanctum::actingAs($this->reception);
        $req = $this->getJson(self::API . "/owner/requests?gym_id={$gym->id}&type=resale")->json('data.data.0');
        $this->postJson(self::API . "/owner/requests/{$req['id']}/reject")->assertOk();
        $this->assertSame('cancelled', \App\Models\Booking::find($booking)->status->value);
        $this->postJson(self::API . '/owner/reception/check', ['gym_id' => $gym->id, 'code' => \App\Models\Booking::find($booking)->code])
            ->assertJsonPath('data.is_valid', false);

        // the seller withdraws a reserved listing: the buyer's booking is cancelled
        $booking = $reserve();
        Sanctum::actingAs($this->trainee);
        $this->deleteJson(self::API . "/market/listings/{$listingId}")->assertOk();
        $this->assertSame('cancelled', \App\Models\Booking::find($booking)->status->value);
        $this->assertSame('active', $subscription->fresh()->status->value);
    }

    /**
     * A sale reserved before 2026-12-20 (no activation booking) finishes on the old four steps; GODGY's
     * share there was the buyer fee.
     */
    public function test_resale_reserved_before_the_change_finishes_on_the_old_steps(): void
    {
        $gym = $this->approvedGym();
        $buyer = User::create(['name' => 'Buyer', 'email' => 'b@test.test', 'password' => 'password', 'type' => UserTypeEnum::TRAINEE]);
        $subscription = $this->planToSell();
        $sale = \App\Models\SubscriptionSale::create([
            'subscription_id' => $subscription->id, 'seller_id' => $this->trainee->id, 'buyer_id' => $buyer->id, 'gym_id' => $gym->id,
            'remaining_days' => 15, 'app_price' => 300, 'min_accepted_price' => 270, 'agreed_price' => 280,
            'seller_fee_rate' => 3, 'buyer_fee_rate' => 5, 'seller_fee' => 8, 'buyer_fee' => 14, 'status' => 'reserved',
        ]);
        app(\App\Services\GymRequestService::class)->open(\App\Enums\GymRequestTypeEnum::RESALE, $gym, $buyer, $sale, 294, 'legacy');

        $balance = $this->balance();
        Sanctum::actingAs($this->reception);
        $req = $this->getJson(self::API . "/owner/requests?gym_id={$gym->id}&type=resale")->json('data.data.0');
        $this->getJson(self::API . "/owner/requests/{$req['id']}")->assertJsonPath('data.resale.flow', 'steps')->assertJsonPath('data.resale.admin_share', 14);
        $this->postJson(self::API . "/owner/requests/{$req['id']}/confirm")->assertStatus(422);
        foreach (['buyer_paid', 'seller_paid', 'transferred'] as $next) {
            $this->postJson(self::API . "/owner/requests/{$req['id']}/advance")->assertOk()->assertJsonPath('data.resale.current_step', $next);
        }
        $this->postJson(self::API . "/owner/requests/{$req['id']}/advance")->assertOk()
            ->assertJsonPath('message', 'Sale complete — EGP 14 taken from your package.');

        $this->assertEquals($balance - 14, $this->balance());
        $this->assertEquals('sold', $subscription->fresh()->status->value);
        $this->assertTrue(Subscription::where('trainee_id', $buyer->id)->where('status', 'active')->exists());
    }

    /**
     * Step 5: a frozen plan, one waiting for its unfreeze, or with an unfreeze request pending can't be
     * sold; once the gym confirms the unfreeze it can, although the one freeze is used.
     */
    public function test_selling_waits_for_the_gym_to_confirm_the_unfreeze(): void
    {
        $gym = $this->approvedGym();
        $subscription = $this->planToSell();
        Sanctum::actingAs($this->trainee);
        $this->postJson(self::API . "/subscriptions/{$subscription->id}/freeze", ['days' => 3, 'starts_at' => now()->toIso8601ZuluString()])->assertOk();

        $this->postJson(self::API . "/subscriptions/{$subscription->id}/sell", ['asking_price' => 300])->assertStatus(409)
            ->assertJsonPath('code', 'unfreeze_not_confirmed')->assertJsonPath('message', 'The gym must confirm the unfreeze first.');
        $this->postJson(self::API . "/subscriptions/{$subscription->id}/unfreeze")->assertOk();
        $this->postJson(self::API . "/subscriptions/{$subscription->id}/sell", ['asking_price' => 300])->assertStatus(409)
            ->assertJsonPath('code', 'unfreeze_not_confirmed');

        Sanctum::actingAs($this->reception);
        $req = $this->getJson(self::API . "/owner/requests?gym_id={$gym->id}&type=unfreeze")->json('data.data.0');
        $this->postJson(self::API . "/owner/requests/{$req['id']}/confirm")->assertOk();

        Sanctum::actingAs($this->trainee);
        $this->getJson(self::API . "/subscriptions/{$subscription->id}")->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.freeze_used', true)->assertJsonPath('data.can_sell', true);
        $this->postJson(self::API . "/subscriptions/{$subscription->id}/sell", ['asking_price' => 300])->assertOk()
            ->assertJsonPath('data.subscription.status', 'listed_for_sale');
    }

    public function test_balance_that_cannot_cover_commission_blocks_bookings_and_low_balance_alert(): void
    {
        $gym = $this->approvedGym();
        $wallet = app(WalletService::class)->walletOf($this->owner);
        $wallet->update(['balance' => 1]);

        Sanctum::actingAs($this->trainee);
        $this->book($this->dayPassId)->assertStatus(409)->assertJsonPath('message', "This gym can't take new bookings right now.");

        $wallet->update(['balance' => 50]);
        app(WalletService::class)->alertIfLow($this->owner);
        $this->assertTrue($this->owner->notifications()->where('data->type', 'balance_low')->exists());

        Sanctum::actingAs($this->owner);
        $this->getJson(self::API . '/owner/wallet')->assertJsonPath('data.is_low', true);
    }

    public function test_staff_permissions_switches_roles_and_owner_deletion(): void
    {
        $gym = $this->approvedGym();

        Sanctum::actingAs($this->reception);
        $this->postJson(self::API . "/owner/gyms/{$gym->id}/services", ['template' => 'sauna', 'daily_capacity' => 1, 'windows' => $this->windows(3, 2, 1)])
            ->assertForbidden()->assertJsonPath('message', "You don't have permission for this.");
        $this->putJson(self::API . "/owner/gyms/{$gym->id}", ['name' => 'Hacked'])->assertForbidden();
        $this->getJson(self::API . "/owner/gyms/{$gym->id}/staff")->assertForbidden();
        $this->getJson(self::API . '/owner/wallet')->assertOk()->assertJsonPath('data.balance', 1050);
        $this->getJson(self::API . '/owner/ledger')->assertForbidden();
        $this->getJson(self::API . "/owner/dashboard?gym_id={$gym->id}")->assertOk()->assertJsonPath('data.package_balance', 1050)->assertJsonPath('data.branch_name', 'Main branch');

        Sanctum::actingAs($this->owner);
        $staffId = $gym->staff()->value('id');
        $this->putJson(self::API . "/owner/staff/{$staffId}/permissions", ['permissions' => ['confirm_entry_cash', 'top_up_package', 'bogus']])
            ->assertOk()->assertJsonPath('data.permissions', ['confirm_entry_cash', 'top_up_package']);
        $this->getJson(self::API . "/owner/gyms/{$gym->id}/roles/reception/permissions")->assertJsonPath('data.permissions', ['confirm_entry_cash', 'confirm_freeze_resale']);
        $this->getJson(self::API . "/owner/gyms/{$gym->id}/roles/cleaner/permissions")->assertNotFound()->assertJsonPath('message', 'Unknown role.');
        $this->getJson(self::API . "/owner/gyms/{$gym->id}/branches")->assertJsonPath('data.0.staff_count', 1);
        $this->postJson(self::API . "/owner/gyms/{$gym->id}/branches", ['name' => 'x'])->assertStatus(422)->assertJsonPath('errors.name.0', 'The branch name is required.');

        $this->patchJson(self::API . "/owner/gyms/{$gym->id}/switches/plan_resale", ['enabled' => false])->assertOk();
        $this->patchJson(self::API . "/owner/gyms/{$gym->id}/switches/sauna", ['enabled' => false])->assertNotFound();
        app(SettingService::class)->set(['feature_freeze_enabled' => false]);
        $this->getJson(self::API . "/owner/gyms/{$gym->id}/switches")->assertJsonFragment(['key' => 'plan_freeze', 'state' => 'admin_locked'])
            ->assertJsonFragment(['key' => 'plan_resale', 'state' => 'off']);
        $this->patchJson(self::API . "/owner/gyms/{$gym->id}/switches/plan_freeze", ['enabled' => true])->assertForbidden()
            ->assertJsonPath('message', 'The admin has locked this setting.');

        Sanctum::actingAs($this->reception->fresh());
        $this->getJson(self::API . '/owner/ledger')->assertOk();
        $this->putJson(self::API . "/owner/gyms/{$gym->id}/roles/reception/permissions", ['permissions' => []])->assertForbidden();

        $outsider = User::create(['name' => 'Other owner', 'email' => 'oo@test.test', 'password' => 'password', 'type' => UserTypeEnum::GYM]);
        Sanctum::actingAs($outsider);
        $this->getJson(self::API . "/owner/gyms/{$gym->id}")->assertNotFound()->assertJsonPath('message', 'Gym not found.');

        Sanctum::actingAs($this->owner);
        $this->getJson(self::API . '/me/deletion-preview')->assertOk()->assertJsonPath('data.wallet_balance', 1050);
        $this->deleteJson(self::API . '/me')->assertOk();

        $this->assertSoftDeleted('users', ['id' => $this->owner->id]);
        $this->assertEquals(1050, (float) PlatformTransaction::where('type', 'account_deletion')->sum('amount'));
        $this->assertEquals('suspended', $gym->fresh()->status->value);
    }

    public function test_single_service_offers_day_rates_and_marketing_ad(): void
    {
        $gym = $this->approvedGym();
        app(SettingService::class)->set(['offer_day_rate_2' => 45, 'marketing_paid' => true, 'marketing_ad_day_rate_2' => 45]);
        Sanctum::actingAs($this->owner);
        $sauna = $this->postJson(self::API . "/owner/gyms/{$gym->id}/services", ['template' => 'sauna', 'daily_capacity' => 5, 'windows' => $this->windows(150, 120, 100)])->json('data.id');

        $this->getJson(self::API . '/app-configs')->assertJsonPath('data.offer_day_rates', ['2' => 45])
            ->assertJsonPath('data.marketing_ad_day_rates', ['2' => 45])->assertJsonPath('data.offer_publish_fee', 30);

        $url  = self::API . "/owner/gyms/{$gym->id}/offers";
        $base = ['reach' => 'area', 'duration_days' => 2];
        $this->postJson($url, $base + ['items' => []])->assertStatus(422)->assertJsonPath('errors.service_ids.0', 'Pick at least one service.');
        $this->postJson($url, $base + ['items' => [['service_id' => $sauna, 'offer_price' => 50], ['service_id' => $sauna, 'offer_price' => 50]]])
            ->assertStatus(422)->assertJsonPath('errors.service_ids.0', 'Up to 4 different services.');
        $this->postJson($url, $base + ['items' => [['service_id' => $sauna, 'offer_price' => 0]]])
            ->assertStatus(422)->assertJsonPath('errors.offer_price.0', 'Enter a price above zero.');
        // the regular price is the cheapest window (100)
        $this->postJson($url, $base + ['items' => [['service_id' => $sauna, 'offer_price' => 120]]])
            ->assertStatus(422)->assertJsonPath('errors.offer_price.0', "The offer price can't be above the regular price.");
        $this->postJson($url, ['reach' => 'area', 'duration_days' => 4, 'items' => [['service_id' => $sauna, 'offer_price' => 80]]])
            ->assertStatus(422)->assertJsonPath('errors.duration_days.0', 'Pick 1, 2 or 3 days.');

        $balance = $this->balance();
        $offers = $this->postJson($url, $base + ['items' => [['service_id' => $sauna, 'offer_price' => 80], ['service_id' => $this->dayPassId, 'offer_price' => 50]]])
            ->assertCreated()->assertJsonCount(2, 'data.offers')
            ->assertJsonPath('data.offers.0.service_ids', [$sauna])->assertJsonPath('data.offers.0.service_names', ['Sauna'])
            ->assertJsonPath('data.offers.0.sum_of_prices', 100)->assertJsonPath('data.offers.0.bundle_price', 80)
            ->assertJsonPath('data.offers.0.publishing_fee', 45)->assertJsonPath('data.offers.0.booking_method', 'app_today')
            ->assertJsonPath('data.offers.0.duration_days', 2)->assertJsonPath('data.offers.0.status', 'live')
            ->assertJsonPath('data.offers.0.valid_until', '2026-11-22T21:59:00Z')
            ->assertJsonPath('data.offers.1.sum_of_prices', 60)
            ->assertJsonPath('message', 'Your offers are live for 2 days.')->json('data.offers');
        // one fee per publish, however many services
        $this->assertEquals($balance - 45, $this->balance());
        $this->getJson(self::API . '/owner/ledger?type=offer_fee')->assertJsonPath('data.total', 1);
        $this->getJson($url)->assertJsonCount(2, 'data');
        $this->getJson(self::API . "/owner/gyms/{$gym->id}/listing")->assertJsonPath('data.gym_id', $gym->id)->assertJsonPath('data.governorate_name', 'Cairo');
        $export = $this->getJson(self::API . '/owner/ledger/export')->assertOk()->json();
        $this->assertStringEndsWith('.csv', $export['data']['url']);

        Sanctum::actingAs($this->trainee);
        $this->getJson(self::API . '/offers?governorate_id=' . $gym->city_id)->assertJsonCount(2, 'data')
            ->assertJsonFragment(['id' => $offers[0]['id'], 'original_price' => 100, 'bundle_price' => 80]);
        $this->book($sauna, extra: ['offer_id' => $offers[0]['id']])->assertCreated()->assertJsonPath('data.amount', 80);

        // trainees browse ads but cannot post
        $this->post(self::API . '/marketing/ads', ['title' => 'Whey', 'phone' => '+201000000011', 'payment_method' => 'package', 'duration_days' => 1], ['Accept' => 'application/json'])->assertForbidden();

        Sanctum::actingAs($this->owner);
        $this->post(self::API . '/marketing/ads', [
            'title' => 'Whey protein', 'description' => '', 'phone' => '+201000000010', 'payment_method' => 'manual_transfer', 'duration_days' => 1,
        ], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonValidationErrors('transfer_reference');
        $this->post(self::API . '/marketing/ads', [
            'title' => 'Whey protein', 'description' => '', 'phone' => '+201000000010', 'payment_method' => 'package', 'duration_days' => 5,
        ], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonValidationErrors('duration_days');

        $balance = $this->balance();
        $ad = $this->post(self::API . '/marketing/ads', [
            'seller_name' => 'Iron House', 'title' => 'Whey protein', 'price' => 1200, 'description' => '',
            'phone' => '+201000000010', 'payment_method' => 'package', 'duration_days' => 2, 'images' => [UploadedFile::fake()->image('w.jpg')],
        ], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.category', 'other')
            ->assertJsonPath('data.is_mine', true)->assertJsonPath('data.posting_fee', 90)->assertJsonPath('data.day_price', 45)
            ->assertJsonPath('data.duration_days', 2)->assertJsonPath('data.seller_name', 'Iron House')
            ->assertJsonPath('data.seller_role', 'owner')->assertJsonPath('data.area_name', $gym->region->name_en)->json('data');
        $this->assertEquals($balance - 90, $this->balance());

        Sanctum::actingAs($this->trainee);
        $this->getJson(self::API . '/marketing/ads')->assertJsonPath('data.total', 0);
        $this->postJson(self::API . "/marketing/ads/{$ad['id']}/favourite")->assertOk()->assertExactJson(['message' => 'Added to favourites.']);
        $this->postJson(self::API . '/marketing/ads/999999/report')->assertNotFound()->assertJsonPath('message', 'Ad not found.');
        $this->deleteJson(self::API . "/marketing/ads/{$ad['id']}")->assertForbidden();
    }

    public function test_offers_paid_by_transfer_wait_for_admin_and_owner_welcome_credit(): void
    {
        // a new owner gets the welcome credit once (admin setting, default 500)
        $token = $this->postJson(self::API . '/auth/register', [
            'full_name' => 'New Owner', 'email' => 'no@test.test', 'phone' => '+201001234599',
            'password' => 'password1', 'password_confirmation' => 'password1', 'role' => 'owner',
        ])->assertCreated()->json('data.token');
        $newOwner = User::where('email', 'no@test.test')->first();
        $this->assertEquals(500, (float) app(WalletService::class)->walletOf($newOwner)->balance);
        app(WalletService::class)->grantSignupCredit($newOwner);
        $this->assertEquals(500, (float) app(WalletService::class)->walletOf($newOwner)->balance);
        $this->assertNotEmpty($token);

        app(SettingService::class)->set(['owner_signup_credit' => 0]);
        $this->postJson(self::API . '/auth/register', [
            'full_name' => 'Other Owner', 'email' => 'oo@test.test', 'phone' => '+201001234598',
            'password' => 'password1', 'password_confirmation' => 'password1', 'role' => 'owner',
        ])->assertCreated();
        $this->assertEquals(0, (float) app(WalletService::class)->walletOf(User::where('email', 'oo@test.test')->first())->balance);

        // offers paid by Vodafone Cash: nothing debited, pending until the admin confirms
        $gym = $this->approvedGym();
        Sanctum::actingAs($this->owner);
        $url     = self::API . "/owner/gyms/{$gym->id}/offers";
        $items   = ['items' => [['service_id' => $this->dayPassId, 'offer_price' => 50]], 'reach' => 'governorate', 'duration_days' => 1];
        $balance = $this->balance();

        $this->post($url, $items + ['payment_method' => 'vodafone_cash'], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors('transfer_reference');
        $offers = $this->post($url, $items + ['payment_method' => 'vodafone_cash', 'transfer_reference' => '01147474747', 'receipt' => UploadedFile::fake()->image('r.jpg')], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('data.offers.0.status', 'pending')->assertJsonPath('data.offers.0.payment_method', 'vodafone_cash')
            ->assertJsonPath('message', 'Your offers were sent. They go live once we confirm your transfer.')->json('data.offers');
        $this->assertEquals($balance, $this->balance());

        Sanctum::actingAs($this->trainee);
        $this->getJson(self::API . '/offers?governorate_id=' . $gym->city_id)->assertJsonCount(0, 'data');

        // admin publishes: live, the fee counts as platform revenue, still nothing debited
        $offer = \App\Models\GymOffer::find($offers[0]['id']);
        $this->assertNotNull($offer->receipt);
        app(\App\Services\Gym\CatalogService::class)->publishOffers($offer);
        $this->assertSame('published', $offer->fresh()->status);
        $this->assertEquals(30, (float) PlatformTransaction::where('type', 'offer_fee')->where('reference_id', $offer->id)->value('amount'));
        $this->assertEquals($balance, $this->balance());
        $this->getJson(self::API . '/offers?governorate_id=' . $gym->city_id)->assertJsonCount(1, 'data');

        // a second transfer the admin rejects never goes live; `instapay` is accepted as insta_pay
        Sanctum::actingAs($this->owner);
        $second = $this->postJson($url, $items + ['payment_method' => 'instapay', 'transfer_reference' => 'IP-1'])
            ->assertCreated()->assertJsonPath('data.offers.0.payment_method', 'insta_pay')->json('data.offers.0.id');
        app(\App\Services\Gym\CatalogService::class)->rejectOffers(\App\Models\GymOffer::find($second), 'No transfer found');
        $this->getJson($url)->assertJsonFragment(['id' => $second, 'status' => 'rejected', 'admin_note' => 'No transfer found']);
        $this->expectException(\App\Exceptions\BusinessException::class);
        app(\App\Services\Gym\CatalogService::class)->publishOffers(\App\Models\GymOffer::find($second));
    }

    public function test_orders_tab_code_confirm_reject_membership_block_and_todays_bookings(): void
    {
        $gym   = $this->approvedGym();
        $other = User::create(['name' => 'Other Trainee', 'email' => 'x@test.test', 'password' => 'password', 'type' => UserTypeEnum::TRAINEE, 'height' => 175, 'weight' => 78]);

        Sanctum::actingAs($this->trainee);
        $booking = $this->book($this->dayPassId)->assertCreated()->json('data');
        Sanctum::actingAs($other);
        $second = $this->book($this->dayPassId, '2026-11-22', 'peak')->assertCreated()->json('data');

        Sanctum::actingAs($this->reception);
        $rows = $this->getJson(self::API . "/owner/requests?gym_id={$gym->id}&type=booking")->assertOk()->assertJsonPath('data.total', 2)->json('data.data');
        $row  = collect($rows)->firstWhere('trainee_id', $this->trainee->id);
        $this->assertSame([
            'type' => 'booking', 'description' => 'Day pass', 'amount' => 60, 'reference' => 'BK-' . $booking['id'], 'service_name' => 'Day pass',
            'window' => 'off_peak', 'window_from' => '06:00', 'window_to' => '11:59', 'date' => '2026-11-21',
        ], array_intersect_key($row, array_flip(['type', 'description', 'amount', 'reference', 'service_name', 'window', 'window_from', 'window_to', 'date'])));
        $this->assertArrayNotHasKey('demo_code', $row);
        $this->assertStringNotContainsString($booking['code'], json_encode($rows));

        $before = $this->balance();
        $this->postJson(self::API . "/owner/requests/{$row['id']}/confirm")->assertStatus(422)->assertJsonPath('errors.code.0', "Type the trainee's code first.");
        $this->postJson(self::API . "/owner/requests/{$row['id']}/confirm", ['code' => '0000'])->assertStatus(422)->assertJsonPath('errors.code.0', 'Wrong code ❌ check it with the trainee.');
        $this->postJson(self::API . "/owner/requests/{$row['id']}/confirm", ['code' => preg_replace('/\D/', '', $booking['code'])])
            ->assertOk()->assertExactJson(['message' => 'Code confirmed — EGP 60 received ✓']);
        $this->assertEquals($before - 6, $this->balance());
        $this->postJson(self::API . "/owner/requests/{$row['id']}/confirm", ['code' => $booking['code']])->assertStatus(409);
        $this->getJson(self::API . "/owner/requests/{$row['id']}")->assertNotFound();

        $this->getJson(self::API . "/owner/bookings?gym_id={$gym->id}&day=today")->assertOk()->assertJsonCount(1, 'data.bookings')
            ->assertJsonPath('data.bookings.0.id', $booking['id'])->assertJsonPath('data.bookings.0.status', 'cash_confirmed')
            ->assertJsonPath('data.bookings.0.amount', 60)->assertJsonPath('data.bookings.0.window_from', '06:00');

        Sanctum::actingAs($this->trainee);
        $this->getJson(self::API . "/bookings/{$booking['id']}")->assertJsonPath('data.status', 'cash_confirmed');

        // reject cancels the booking
        Sanctum::actingAs($this->owner);
        $secondRow = $this->getJson(self::API . "/owner/requests?gym_id={$gym->id}&type=booking")->assertJsonPath('data.total', 1)->json('data.data.0');
        $this->postJson(self::API . "/owner/requests/{$secondRow['id']}/reject")->assertOk()->assertExactJson(['message' => 'Booking cancelled — the trainee was told.']);
        Sanctum::actingAs($other);
        $this->getJson(self::API . "/bookings/{$second['id']}")->assertJsonPath('data.status', 'cancelled');

        // a trainee's own cancel removes the row
        $third = $this->book($this->dayPassId, '2026-11-22', 'peak')->assertCreated()->json('data');
        $this->postJson(self::API . "/bookings/{$third['id']}/cancel")->assertOk();
        Sanctum::actingAs($this->owner);
        $this->getJson(self::API . "/owner/requests?gym_id={$gym->id}&type=booking")->assertJsonPath('data.total', 0);

        // membership request: no money moves
        $membership = \App\Models\GymMembership::create(['gym_id' => $gym->id, 'trainee_id' => $other->id]);
        app(\App\Services\GymRequestService::class)->open(\App\Enums\GymRequestTypeEnum::MEMBERSHIP, $gym, $other, $membership, 0, 'Membership request');
        $member = $this->getJson(self::API . "/owner/requests?gym_id={$gym->id}&type=membership")->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.data.0.amount', 0)->assertJsonPath('data.data.0.height_cm', 175)->assertJsonPath('data.data.0.weight_kg', 78)
            ->assertJsonPath('data.data.0.description', 'Membership request')->json('data.data.0');
        $balance = $this->balance();
        $this->postJson(self::API . "/owner/requests/{$member['id']}/confirm")->assertOk()->assertExactJson(['message' => 'Other Trainee is now a member ✓']);
        $this->assertEquals('active', $membership->fresh()->status);
        $this->assertEquals($balance, $this->balance());

        // block: waiting bookings cancelled, rows removed, no new bookings
        Sanctum::actingAs($other);
        $waiting = $this->book($this->dayPassId, '2026-11-22', 'peak')->assertCreated()->json('data');
        Sanctum::actingAs($this->reception);
        $this->postJson(self::API . '/owner/trainees/999999/block', ['gym_id' => $gym->id])->assertNotFound();
        $this->postJson(self::API . "/owner/trainees/{$other->id}/block", ['gym_id' => $gym->id])->assertOk()->assertExactJson(['message' => 'Other Trainee was blocked 🚫']);
        $this->getJson(self::API . "/owner/requests?gym_id={$gym->id}")->assertJsonPath('data.total', 0);
        Sanctum::actingAs($other);
        $this->getJson(self::API . "/bookings/{$waiting['id']}")->assertJsonPath('data.status', 'cancelled');
        $this->book($this->dayPassId, '2026-11-22', 'peak')->assertForbidden()->assertJsonPath('message', "This gym can't take bookings from you.");

        Sanctum::actingAs($this->trainee);
        $this->postJson(self::API . "/owner/trainees/{$other->id}/block", ['gym_id' => $gym->id])->assertForbidden();
    }
}
