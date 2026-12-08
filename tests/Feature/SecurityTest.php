<?php

namespace Tests\Feature;

use App\Enums\UserTypeEnum;
use App\Models\User;
use App\Notifications\PasswordResetCode;
use App\Services\WalletService;
use Database\Seeders\PermissionSeeder;
use Fisal\Otp\Otp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Sign-in hardening: Google audience check, OTP guessing, public exports, token lifetime.
 */
class SecurityTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1';

    private const PHONE = '+201000000021';

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_google_sign_in_is_refused_without_client_ids(): void
    {
        config(['services.google.client_ids' => []]);
        Http::fake();

        $this->postJson(self::API . '/auth/google', ['id_token' => 'any', 'role' => 'trainee'])
            ->assertForbidden()
            ->assertJsonPath('message', 'Google sign-in is not available right now.');

        Http::assertNothingSent();
    }

    public function test_google_token_issued_to_another_app_is_rejected(): void
    {
        config(['services.google.client_ids' => ['godgy-android']]);
        Http::fake(['oauth2.googleapis.com/*' => Http::response([
            'aud' => 'some-other-app', 'sub' => '123', 'email' => 'victim@test.test', 'email_verified' => 'true',
        ])]);

        $this->postJson(self::API . '/auth/google', ['id_token' => 'stolen', 'role' => 'trainee'])
            ->assertStatus(422)->assertJsonValidationErrors('id_token');

        $this->assertDatabaseMissing('users', ['email' => 'victim@test.test']);
    }

    public function test_wrong_otp_codes_lock_the_phone_even_after_a_new_code(): void
    {
        User::create(['name' => 'Staff', 'phone' => self::PHONE, 'type' => UserTypeEnum::TRAINEE]);
        $otp = app(Otp::class);

        $code  = $otp->generate(self::PHONE, 'numeric', 4, 10)->token;
        $wrong = $code === '0000' ? '1111' : '0000';
        for ($i = 0; $i < 5; $i++) {
            $this->postJson(self::API . '/auth/otp/verify', ['phone' => self::PHONE, 'code' => $wrong])
                ->assertStatus(422)->assertJsonPath('errors.code.0', 'Invalid or expired OTP');
        }

        // Asking for a new code does not reset the count: even the right code is refused
        $code = $otp->generate(self::PHONE, 'numeric', 4, 10)->token;
        $this->postJson(self::API . '/auth/otp/verify', ['phone' => self::PHONE, 'code' => $code])
            ->assertStatus(422)->assertJsonPath('errors.code.0', 'Too many wrong codes. Try again in 15 minutes.');

        // After the lock (15 minutes) a fresh code works
        Carbon::setTestNow(now()->addMinutes(16));
        $code = $otp->generate(self::PHONE, 'numeric', 4, 10)->token;
        $this->postJson(self::API . '/auth/otp/verify', ['phone' => self::PHONE, 'code' => $code])
            ->assertOk()->assertJsonStructure(['data' => ['token']]);
    }

    public function test_forgot_password_emails_a_code_then_resets_with_a_one_use_token(): void
    {
        Notification::fake();
        $user = User::create(['name' => 'Trainee', 'email' => 'reset@example.com', 'phone' => self::PHONE,
            'password' => 'old-password', 'type' => UserTypeEnum::TRAINEE]);
        $old = $user->createToken('mobile')->plainTextToken;

        $this->postJson(self::API . '/auth/forgot-password', ['email' => 'reset@example.com'])
            ->assertOk()->assertJsonPath('data.resend_after', 60);
        $code = null;
        Notification::assertSentTo($user, PasswordResetCode::class, function (PasswordResetCode $n) use (&$code) {
            $code = $n->code;

            return true;
        });
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);

        // An immediate resend is throttled
        $this->postJson(self::API . '/auth/forgot-password', ['email' => 'reset@example.com'])
            ->assertStatus(429)->assertHeader('Retry-After');

        $wrong = $code === '000000' ? '111111' : '000000';
        $this->postJson(self::API . '/auth/reset-password/verify', ['email' => 'reset@example.com', 'code' => $wrong])
            ->assertStatus(422)->assertJsonValidationErrors('code');

        $token = $this->postJson(self::API . '/auth/reset-password/verify', ['email' => 'reset@example.com', 'code' => $code])
            ->assertOk()->json('data.reset_token');

        $body = ['email' => 'reset@example.com', 'code' => $code, 'password' => 'new-password', 'password_confirmation' => 'new-password'];
        $this->postJson(self::API . '/auth/reset-password', $body + ['reset_token' => 'forged'])
            ->assertStatus(422)->assertJsonValidationErrors('reset_token');
        $this->postJson(self::API . '/auth/reset-password', $body + ['reset_token' => $token])
            ->assertOk()->assertJsonMissingPath('data.token');

        $this->assertTrue(Hash::check('new-password', $user->fresh()->password));
        // One use, and old sessions are signed out
        $this->postJson(self::API . '/auth/reset-password', $body + ['reset_token' => $token])->assertStatus(422);
        $this->app['auth']->forgetGuards();
        $this->withToken($old)->getJson(self::API . '/me')->assertUnauthorized();
    }

    public function test_forgot_password_does_not_reveal_unknown_emails(): void
    {
        Notification::fake();

        $this->postJson(self::API . '/auth/forgot-password', ['email' => 'nobody@example.com'])
            ->assertOk()->assertJsonPath('data.resend_after', 60);
        Notification::assertNothingSent();
        $this->postJson(self::API . '/auth/reset-password/verify', ['email' => 'nobody@example.com', 'code' => '123456'])
            ->assertStatus(422)->assertJsonValidationErrors('code');
    }

    public function test_ledger_export_has_an_unguessable_name_and_is_pruned(): void
    {
        Storage::fake('public');
        $this->seed(PermissionSeeder::class);
        $owner = User::create(['name' => 'Owner', 'email' => 'o@test.test', 'password' => 'password', 'type' => UserTypeEnum::GYM]);
        app(WalletService::class)->walletOf($owner);

        Sanctum::actingAs($owner);
        $url = $this->getJson(self::API . '/owner/ledger/export')->assertOk()->json('data.url');

        $this->assertMatchesRegularExpression('#/exports/ledger-[A-Za-z0-9]{40}\.csv$#', $url);
        $this->assertCount(1, Storage::disk('public')->files('exports'));

        $this->artisan('app:prune-exports')->assertSuccessful();
        $this->assertCount(1, Storage::disk('public')->files('exports'), 'a fresh export is kept');

        Carbon::setTestNow(now()->addHours(25));
        $this->artisan('app:prune-exports')->assertSuccessful();
        $this->assertCount(0, Storage::disk('public')->files('exports'));
    }

    public function test_mobile_tokens_expire_after_sixty_days(): void
    {
        $user  = User::create(['name' => 'Trainee', 'email' => 't@test.test', 'password' => 'password', 'type' => UserTypeEnum::TRAINEE]);
        $token = $user->createToken('mobile')->plainTextToken;

        $this->withToken($token)->getJson(self::API . '/me')->assertOk();

        Carbon::setTestNow(now()->addDays(61));
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson(self::API . '/me')->assertUnauthorized();
    }
}
