<?php

namespace Tests\Feature;

use App\Enums\GymStatusEnum;
use App\Enums\UserTypeEnum;
use App\Models\AdminNotification;
use App\Models\Booking;
use App\Models\City;
use App\Models\DeviceToken;
use App\Models\Gym;
use App\Models\TopupPackage;
use App\Models\TopupRequest;
use App\Models\User;
use App\Services\Notifier;
use App\Support\QuietHours;
use Database\Seeders\AdminSeeder;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\LocationSeeder;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Notifications system (docs/NOTIFICATIONS_SYSTEM.md): who hears about what, the in-app rows,
 * device tokens, the admin queue and the scheduled reminders. Queue is `sync` in tests.
 * Cairo is UTC+2: 06:00 UTC = 08:00 local.
 */
class NotificationSystemTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1';

    private User $owner;
    private User $trainee;
    private User $reception;
    private User $admin;
    private Gym $gym;
    private int $dayPassId;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-21 06:00:00', 'UTC'));
        Storage::fake('public');

        $this->seed([PermissionSeeder::class, AdminSeeder::class, LocationSeeder::class, CatalogSeeder::class]);
        $this->withoutMiddleware([
            \Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect::class,
            \Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter::class,
        ]);

        $this->admin   = User::where('email', env('ADMIN_EMAIL', 'admin@admin.com'))->first();
        $this->owner   = User::create(['name' => 'Owner', 'email' => 'o@test.test', 'phone' => '+201000000010', 'password' => 'password', 'type' => UserTypeEnum::GYM]);
        $this->trainee = User::create(['name' => 'Trainee Person', 'email' => 't@test.test', 'phone' => '+201000000011', 'password' => 'password', 'type' => UserTypeEnum::TRAINEE]);
    }

    private function windows(int $peak, int $mid, int $off): array
    {
        return [
            ['window' => 'off_peak', 'from' => '06:00', 'to' => '11:59', 'price' => $off],
            ['window' => 'mid', 'from' => '12:00', 'to' => '16:59', 'price' => $mid],
            ['window' => 'peak', 'from' => '17:00', 'to' => '23:59', 'price' => $peak],
        ];
    }

    /** Owner submits a gym; the admin approves it on the dashboard; day pass, reception, 1050 balance. */
    private function approvedGym(): Gym
    {
        Sanctum::actingAs($this->owner);
        $cairo = City::where('name_en', 'Cairo')->first();
        $gym = $this->postJson(self::API . '/owner/gyms', [
            'name' => 'Iron House', 'branch_name' => '', 'governorate_id' => $cairo->id, 'area_id' => $cairo->regions()->value('id'),
            'address' => 'Abbas El Akkad St.', 'equipment' => ['cardio'], 'opens_at' => '06:00', 'closes_at' => '23:00',
        ])->assertCreated()->json('data');
        $this->postJson(self::API . "/owner/gyms/{$gym['id']}/submit", ['services' => [[
            'template' => 'crossfit', 'kind' => 'add_on', 'windows' => array_map(fn ($w) => $w + ['max_attendance' => 20], $this->windows(150, 120, 90)),
            'negotiation_enabled' => false, 'min_accepted_price' => null,
        ]]])->assertOk();

        $this->assertDatabaseHas('admin_notifications', ['type' => 'gym_submitted', 'subject_id' => $gym['id'], 'priority' => 'high', 'handled_at' => null]);

        $this->actingAs($this->admin)->postJson("/admin/gym-requests/{$gym['id']}/approve")->assertOk();
        $this->assertNotNull(AdminNotification::where('type', 'gym_submitted')->value('handled_at'));
        $this->assertSame(1, $this->rows($this->owner, 'gym_approved'));

        Gym::find($gym['id'])->update(['freeze_enabled' => true, 'negotiation_enabled' => true, 'sale_enabled' => true]);
        $this->gym = Gym::find($gym['id']);

        Sanctum::actingAs($this->owner);
        $this->dayPassId = $this->postJson(self::API . "/owner/gyms/{$gym['id']}/services", [
            'template' => 'day_pass', 'daily_capacity' => 5, 'negotiation_enabled' => false, 'windows' => $this->windows(100, 80, 60),
        ])->assertCreated()->json('data.id');
        $this->postJson(self::API . "/owner/gyms/{$gym['id']}/staff", [
            'name' => 'Mona Ali', 'phone' => '+201000000012', 'branch_id' => $gym['branches'][0]['id'], 'role' => 'reception',
        ])->assertCreated();
        $this->reception = User::where('phone', '+201000000012')->first();

        $this->post(self::API . '/owner/top-ups', [
            'package_id' => TopupPackage::where('name_en', 'Silver package')->value('id'), 'method' => 'vodafone_cash',
            'reference' => 'VC-12345', 'receipt' => UploadedFile::fake()->image('r.jpg'),
        ], ['Accept' => 'application/json'])->assertCreated();
        $this->assertDatabaseHas('admin_notifications', ['type' => 'topup_requested', 'priority' => 'high', 'handled_at' => null]);

        $this->actingAs($this->admin)->postJson('/admin/topups/' . TopupRequest::value('id') . '/approve')->assertOk();
        $this->assertNotNull(AdminNotification::where('type', 'topup_requested')->value('handled_at'));
        $this->assertSame(1, $this->rows($this->owner, 'topup_approved'));

        return $this->gym;
    }

    private function rows(User $user, string $type): int
    {
        return DatabaseNotification::where('notifiable_id', $user->id)->where('data->type', $type)->count();
    }

    public function test_booking_reaches_the_gym_side_and_the_trainee_keeps_a_receipt(): void
    {
        $gym = $this->approvedGym();

        Sanctum::actingAs($this->trainee);
        $booking = $this->postJson(self::API . '/bookings', [
            'gym_id' => $gym->id, 'service_id' => $this->dayPassId, 'date' => '2026-11-21', 'window' => 'off_peak',
        ])->assertCreated()->json('data');

        // owner + reception (confirm_entry_cash) hear about it; the trainee gets a bell-only receipt
        foreach ([$this->owner, $this->reception] as $user) {
            $row = DatabaseNotification::where('notifiable_id', $user->id)->where('data->type', 'booking_new')->sole();
            $this->assertSame('gym', $row->audience);
            $this->assertSame($gym->id, (int) $row->gym_id);
            $this->assertSame('/owner/requests', $row->data['deep_link']);
            $this->assertStringContainsString('EGP 60', $row->data['body_en']);
            $this->assertStringContainsString('60 ج.م', $row->data['body_ar']);
        }
        $this->assertSame(1, $this->rows($this->trainee, 'booking_confirmed'));
        $this->assertSame(0, $this->rows($this->trainee, 'booking_new'));

        $this->withHeader('Accept-Language', 'en')->getJson(self::API . '/notifications')->assertOk()
            ->assertJsonPath('data.data.0.type', 'booking_confirmed')
            ->assertJsonPath('data.data.0.deep_link', '/trainee/bookings')
            ->assertJsonPath('data.data.0.gym_id', null)
            ->assertJsonPath('data.data.0.data.booking_id', $booking['id']);

        // reception confirms the cash: the trainee must approve; the reception (actor) gets nothing
        Sanctum::actingAs($this->reception);
        $before = DatabaseNotification::where('notifiable_id', $this->reception->id)->count();
        $this->postJson(self::API . "/owner/reception/{$booking['id']}/confirm", ['gym_id' => $gym->id, 'amount_received' => 60])->assertOk();
        $this->assertSame($before, DatabaseNotification::where('notifiable_id', $this->reception->id)->count());

        $approval = DatabaseNotification::where('notifiable_id', $this->trainee->id)->where('data->type', 'cash_approval')->sole();
        $this->assertSame('high', $approval->priority);

        // the trainee disputes: the gym hears it and the admin queue gets the dispute
        Sanctum::actingAs($this->trainee);
        $this->postJson(self::API . "/bookings/{$booking['id']}/dispute", ['reason' => 'I paid 50'])->assertOk();
        $this->assertSame(1, $this->rows($this->owner, 'cash_disputed'));
        $this->assertSame(1, $this->rows($this->reception, 'cash_disputed'));
        $this->assertDatabaseHas('admin_notifications', ['type' => 'cash_disputed', 'subject_id' => $booking['id'], 'handled_at' => null]);
    }

    public function test_the_same_fact_is_stored_once(): void
    {
        $gym = $this->approvedGym();
        $booking = Booking::create([
            'code' => 'GD-111111', 'trainee_id' => $this->trainee->id, 'gym_id' => $gym->id, 'gym_service_id' => $this->dayPassId,
            'booking_date' => '2026-11-21', 'tier' => 'off_peak', 'window_starts_at' => '06:00', 'window_ends_at' => '11:59', 'price' => 60, 'status' => 'booked',
        ]);

        foreach ([1, 2] as $_) {
            Notifier::users($this->trainee, 'cash_approval', ['gym' => Notifier::name($gym), 'amount' => 60], ['subject' => $booking, 'except' => null]);
        }

        $this->assertSame(1, $this->rows($this->trainee, 'cash_approval'));
    }

    public function test_device_tokens_register_move_and_unregister(): void
    {
        Sanctum::actingAs($this->trainee);
        $this->withHeader('Accept-Language', 'en')->postJson(self::API . '/me/device-token', ['fcm_token' => 'tok-1', 'platform' => 'android'])->assertOk();
        $this->assertDatabaseHas('device_tokens', ['user_id' => $this->trainee->id, 'locale' => 'en', 'platform' => 'android']);

        // the phone signs in with another account: the token moves, it is not duplicated
        Sanctum::actingAs($this->owner);
        $this->postJson(self::API . '/me/device-token', ['fcm_token' => 'tok-1', 'platform' => 'android'])->assertOk();
        $this->assertSame(1, DeviceToken::count());
        $this->assertSame($this->owner->id, DeviceToken::value('user_id'));

        $this->deleteJson(self::API . '/me/device-token', ['fcm_token' => 'tok-1'])->assertOk();
        $this->assertSame(0, DeviceToken::count());

        // signing out (revoking the session) drops the phone of that session
        $token = $this->trainee->createToken('app');
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer ' . $token->plainTextToken)
            ->postJson(self::API . '/me/device-token', ['fcm_token' => 'tok-2', 'platform' => 'ios'])->assertOk();
        $this->assertSame($token->accessToken->id, DeviceToken::value('sanctum_token_id'));
        $token->accessToken->delete();
        $this->assertSame(0, DeviceToken::count());
    }

    public function test_gym_filter_and_unread_count(): void
    {
        $gym = $this->approvedGym();
        Notifier::gym($gym, 'requests_waiting', ['count' => 2, 'list' => 'x'], ['subject' => $gym, 'except' => null]);
        Notifier::users($this->owner, 'welcome_owner', [], ['subject' => $this->owner]);

        Sanctum::actingAs($this->owner);
        $all = $this->getJson(self::API . '/notifications')->json('data.total');
        $this->getJson(self::API . '/notifications?gym_id=' . ($gym->id + 999))->assertJsonPath('data.total', $all - DatabaseNotification::where('notifiable_id', $this->owner->id)->whereNotNull('gym_id')->count());
        $this->getJson(self::API . '/notifications/unread-count')->assertJsonPath('data.unread_count', $all);

        $id = $this->getJson(self::API . '/notifications')->json('data.data.0.id');
        $this->postJson(self::API . "/notifications/{$id}/read")->assertOk();
        $this->getJson(self::API . '/notifications/unread-count')->assertJsonPath('data.unread_count', $all - 1);
    }

    public function test_reminders_fire_once(): void
    {
        $gym = $this->approvedGym();
        $booking = Booking::create([
            'code' => 'GD-222222', 'trainee_id' => $this->trainee->id, 'gym_id' => $gym->id, 'gym_service_id' => $this->dayPassId,
            'booking_date' => '2026-11-21', 'tier' => 'off_peak', 'window_starts_at' => '08:30:00', 'window_ends_at' => '11:59:00', 'price' => 60, 'status' => 'booked',
        ]);

        $this->artisan('app:notification-reminders')->assertSuccessful();
        $this->artisan('app:notification-reminders')->assertSuccessful();

        $row = DatabaseNotification::where('notifiable_id', $this->trainee->id)->where('data->type', 'booking_reminder')->sole();
        $this->assertStringContainsString('GD-222222', $row->data['body_en']);
        $this->assertSame($booking->id, $row->data['data']['booking_id']);
    }

    public function test_admin_queue_page_read_state_and_manual_handling(): void
    {
        Notifier::admins('account_deleted', ['owner' => 'Karim', 'gym' => 'Iron House', 'balance' => 10, 'plans' => 0, 'bookings' => 0],
            ['subject' => $this->owner, 'route_params' => []]);
        $item = AdminNotification::sole();

        $this->actingAs($this->admin)->getJson('/notifications/count')->assertJsonPath('unread_count', 1);
        $this->actingAs($this->admin)->get('/admin/notifications')->assertOk()->assertSee('Karim');
        $this->actingAs($this->admin)->get("/admin/notifications/{$item->id}/open")->assertRedirect();
        $this->actingAs($this->admin)->getJson('/notifications/count')->assertJsonPath('unread_count', 0);

        $this->actingAs($this->admin)->postJson("/admin/notifications/{$item->id}/handle")->assertOk();
        $this->assertSame($this->admin->id, $item->fresh()->handled_by);
        $this->actingAs($this->admin)->getJson('/admin/notifications?status=open')->assertJsonPath('meta.total', 0);
    }

    /** Support: the person writes, the team answers from the dashboard, a closed ticket reopens. */
    public function test_support_conversation(): void
    {
        $open = fn () => AdminNotification::open()->where('type', 'support_message')->count();
        Sanctum::actingAs($this->trainee);
        $this->postJson(self::API . '/tickets', ['message' => 'Hi'])->assertStatus(422)->assertJsonValidationErrors('subject');
        $id = $this->postJson(self::API . '/tickets', ['subject' => 'Payment', 'message' => 'I paid twice'])
            ->assertCreated()->assertJsonPath('data.status', 'open')->assertJsonPath('data.messages.0.is_admin', false)->json('data.id');
        $this->postJson(self::API . "/tickets/{$id}/reply", ['message' => 'Any news?'])->assertOk()->assertJsonCount(2, 'data.messages');
        $this->assertSame(1, $open());   // one item for the round
        $item = AdminNotification::where('type', 'support_message')->sole();
        $this->assertStringContainsString('Any news?', $item->body_en);
        $this->assertStringContainsString("ticket={$id}", $item->link());

        // the team answers: the item is handled and the person is told, with a link to the conversation
        $this->actingAs($this->admin)->get("/admin/tickets?ticket={$id}")->assertOk()->assertSee('I paid twice');
        $this->actingAs($this->admin)->post("/admin/tickets/{$id}/reply", ['message' => 'We are checking'])->assertRedirect();
        $this->assertSame(0, $open());
        $row = DatabaseNotification::where('notifiable_id', $this->trainee->id)->where('data->type', 'ticket_replied')->sole();
        $this->assertSame("/support/{$id}", $row->data['deep_link']);

        Sanctum::actingAs($this->trainee);
        $this->getJson(self::API . '/tickets')->assertOk()->assertJsonPath('data.data.0.status', 'answered')->assertJsonPath('data.data.0.last_message', 'We are checking');
        $this->actingAs($this->admin)->deleteJson("/admin/tickets/{$id}")->assertOk();

        // closed: the team can't answer, the person can, and that is a new item for the team
        $this->actingAs($this->admin)->postJson("/admin/tickets/{$id}/reply", ['message' => 'x'])->assertStatus(409);
        Sanctum::actingAs($this->trainee);
        $this->getJson(self::API . "/tickets/{$id}")->assertJsonPath('data.status', 'closed');
        $this->postJson(self::API . "/tickets/{$id}/reply", ['message' => 'Still wrong'])->assertOk()->assertJsonPath('data.status', 'open');
        $this->assertSame(1, $open());

        // nobody else's
        Sanctum::actingAs($this->owner);
        $this->getJson(self::API . "/tickets/{$id}")->assertForbidden();
        $this->postJson(self::API . "/tickets/{$id}/reply", ['message' => 'x'])->assertForbidden();
        $this->getJson(self::API . '/tickets')->assertJsonCount(0, 'data.data');
    }

    public function test_quiet_hours_and_registry(): void
    {
        $this->assertNull(QuietHours::until(Carbon::parse('2026-11-21 08:00:00', 'UTC')));                 // 10:00 Cairo
        $this->assertEquals(Carbon::parse('2026-11-22 06:00:00', 'UTC'), QuietHours::until(Carbon::parse('2026-11-21 21:30:00', 'UTC'))); // 23:30 Cairo
        $this->assertEquals(Carbon::parse('2026-11-22 06:00:00', 'UTC'), QuietHours::until(Carbon::parse('2026-11-22 01:00:00', 'UTC'))); // 03:00 Cairo

        $registry = config('notifications.deep_links');
        foreach (config('notifications.types') as $key => $def) {
            if (! empty($def['link'])) {
                $this->assertContains($def['link'], $registry, "$key links outside the registry");
            }
            foreach (['ar', 'en'] as $lang) {
                $this->assertNotSame("notify.$key.title", __("notify.$key.title", [], $lang), "$key has no $lang title");
            }
        }
    }
}
