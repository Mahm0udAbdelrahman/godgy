<?php

namespace Tests\Feature;

use App\Enums\UserTypeEnum;
use App\Models\User;
use App\Services\Api\FirebaseTokenVerifier;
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

    private ?array $firebaseClaims = null;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_google_sign_in_is_refused_without_the_service_account_file(): void
    {
        config(['services.firebase.credentials' => null]);
        // A server set-up problem, not "invalid token"
        $this->postJson(self::API . '/auth/google', ['id_token' => 'any', 'role' => 'trainee'])
            ->assertForbidden()
            ->assertJsonPath('message', 'Google sign-in is not available right now.');

        config(['services.firebase.credentials' => 'app/firebase/missing.json']);
        $this->postJson(self::API . '/auth/google', ['id_token' => 'any', 'role' => 'trainee'])
            ->assertForbidden();
    }

    public function test_google_sign_in_rejects_a_forged_token(): void
    {
        if (! is_file(storage_path('app/firebase/service-account.json'))) {
            $this->markTestSkipped('No Firebase service account in storage/app/firebase.');
        }
        config(['services.firebase.credentials' => 'app/firebase/service-account.json']);

        $this->postJson(self::API . '/auth/google', ['id_token' => 'not-a-jwt', 'role' => 'trainee'])
            ->assertStatus(422)->assertJsonValidationErrors('id_token');
    }

    public function test_google_sign_in_creates_once_then_finds_by_firebase_uid(): void
    {
        $this->fakeFirebase(['email' => 'New.Owner@Gmail.com', 'name' => 'New Owner']);

        $first = $this->postJson(self::API . '/auth/google', ['id_token' => 'ok', 'role' => 'owner'])
            ->assertOk()->assertJsonPath('data.user.role', 'owner')->assertJsonPath('data.user.phone', null);
        $id = $first->json('data.user.id');
        $this->assertDatabaseHas('users', ['id' => $id, 'email' => 'new.owner@gmail.com', 'firebase_uid' => 'uid-1',
            'google_id' => 'g-1', 'auth_provider' => 'google', 'password' => null]);

        // The role is only used to create the account
        $this->postJson(self::API . '/auth/google', ['id_token' => 'ok', 'role' => 'trainee'])
            ->assertOk()->assertJsonPath('data.user.id', $id)->assertJsonPath('data.user.role', 'owner');
    }

    public function test_google_sign_in_links_an_existing_account_only_with_a_verified_email(): void
    {
        $user = User::create(['name' => 'Ali', 'email' => 'ali@example.com', 'password' => 'secret-123',
            'type' => UserTypeEnum::TRAINEE]);

        $this->fakeFirebase(['email' => 'ali@example.com', 'email_verified' => false]);
        $this->postJson(self::API . '/auth/google', ['id_token' => 'ok'])
            ->assertStatus(422)->assertJsonValidationErrors('email');
        $this->assertNull($user->fresh()->firebase_uid);

        $this->fakeFirebase(['email' => 'ali@example.com']);
        $this->postJson(self::API . '/auth/google', ['id_token' => 'ok', 'role' => 'owner'])
            ->assertOk()->assertJsonPath('data.user.id', $user->id)->assertJsonPath('data.user.role', 'trainee');
        $this->assertSame('uid-1', $user->fresh()->firebase_uid);
        $this->assertSame('Ali', $user->fresh()->name);
    }

    public function test_google_sign_in_refuses_other_providers_and_dashboard_accounts(): void
    {
        $this->fakeFirebase(['firebase' => ['sign_in_provider' => 'password']]);
        $this->postJson(self::API . '/auth/google', ['id_token' => 'ok'])
            ->assertStatus(422)->assertJsonValidationErrors('id_token');

        $admin = User::create(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'secret-123']);
        $this->fakeFirebase(['email' => 'admin@example.com']);
        $this->postJson(self::API . '/auth/google', ['id_token' => 'ok'])->assertForbidden();
        $this->assertNull($admin->fresh()->firebase_uid);
    }

    /**
     * Stands in for Firebase: the claims of a verified Google sign-in token.
     */
    private function fakeFirebase(array $claims): void
    {
        $claims += [
            'sub'            => 'uid-1',
            'email'          => 'someone@gmail.com',
            'email_verified' => true,
            'name'           => 'Someone',
            'picture'        => 'https://lh3.googleusercontent.com/a/x=s96-c',
            'firebase'       => ['sign_in_provider' => 'google.com', 'identities' => ['google.com' => ['g-1']]],
        ];
        // The controller (and the verifier in it) is reused across requests, so the mock is
        // registered once and reads the latest claims at call time.
        $first = $this->firebaseClaims === null;
        $this->firebaseClaims = $claims;
        if ($first) {
            $this->mock(FirebaseTokenVerifier::class, fn ($mock) => $mock->shouldReceive('claims')
                ->andReturnUsing(fn () => $this->firebaseClaims));
        }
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

    public function test_forgot_password_tells_when_no_account_has_the_email(): void
    {
        Notification::fake();

        $this->postJson(self::API . '/auth/forgot-password', ['email' => 'nobody@example.com'])
            ->assertStatus(422)->assertJsonPath('errors.email.0', 'No account uses this email.');
        Notification::assertNothingSent();

        // A typo does not start the resend countdown for the right address
        $user = User::create(['name' => 'T', 'email' => 'nobody@example.com', 'type' => UserTypeEnum::TRAINEE]);
        $this->postJson(self::API . '/auth/forgot-password', ['email' => 'nobody@example.com'])->assertOk();
        Notification::assertSentTo($user, PasswordResetCode::class);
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
