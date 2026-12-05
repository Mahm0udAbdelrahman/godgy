<?php

namespace App\Services\Api;

use App\Enums\UserTypeEnum;
use App\Exceptions\BusinessException;
use App\Helpers\OTPHelper;
use App\Models\User;
use App\Services\SettingService;
use App\Services\WalletService;
use Fisal\Otp\Otp;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Sign-in with email + password, Google, or a phone OTP.
 * OTP sign-in is switched on/off by the admin (setting "otp_enabled"); staff, who have no
 * password, can always sign in with an OTP.
 */
class LoginService
{
    public const OTP_RESEND_AFTER = 60;

    /** Wrong codes allowed per phone before verification is locked for OTP_LOCK_SECONDS. */
    public const OTP_MAX_WRONG = 5;

    public const OTP_LOCK_SECONDS = 900;

    public function __construct(private Otp $otp, private SettingService $settings, private WalletService $wallet) {}

    /**
     * @return array{0: User, 1: string}
     */
    public function register(array $data): array
    {
        $user = User::create([
            'name'              => $data['full_name'],
            'email'             => $data['email'],
            'phone'             => $data['phone'],
            'password'          => $data['password'],
            'type'              => $data['role'],
            'email_verified_at' => now(),
            'locale'            => app()->getLocale(),
        ]);

        if ($user->isGymOwner()) {
            $this->wallet->walletOf($user);
        }

        return [$user, $this->issueToken($user)];
    }

    public function login(string $email, string $password): array
    {
        $user = User::where('email', $email)->whereNotNull('type')->first();

        if (! $user || ! $user->password || ! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages(['email' => [__('These credentials do not match our records.')]]);
        }

        $this->assertActive($user);

        return [$user, $this->issueToken($user)];
    }

    /**
     * Sign in / sign up with a Google ID token obtained by the mobile app.
     */
    public function google(string $idToken, string $role): array
    {
        // Without the app's client ids a token issued to ANY Google app would be accepted,
        // so another app could sign its users in here as themselves: refuse instead.
        $allowed = config('services.google.client_ids');
        if (empty($allowed)) {
            Log::error('Google sign-in refused: GOOGLE_CLIENT_IDS is not configured.');
            throw BusinessException::forbidden(__('Google sign-in is not available right now.'));
        }

        $response = Http::timeout(10)->get('https://oauth2.googleapis.com/tokeninfo', ['id_token' => $idToken]);
        $payload  = $response->json();

        if (! $response->successful() || empty($payload['email']) || ($payload['email_verified'] ?? 'false') !== 'true'
            || ! in_array($payload['aud'] ?? '', $allowed, true)) {
            throw ValidationException::withMessages(['id_token' => [__('Invalid Google account.')]]);
        }

        $user = User::where('google_id', $payload['sub'])->orWhere('email', $payload['email'])->first();

        if (! $user) {
            $user = User::create([
                'name'              => $payload['name'] ?? Str::before($payload['email'], '@'),
                'email'             => $payload['email'],
                'google_id'         => $payload['sub'],
                'image'             => $payload['picture'] ?? null,
                'type'              => $role,
                'email_verified_at' => now(),
            ]);
            if ($user->isGymOwner()) {
                $this->wallet->walletOf($user);
            }
        } elseif (! $user->google_id) {
            $user->update(['google_id' => $payload['sub']]);
        }

        $this->assertActive($user);

        return [$user, $this->issueToken($user)];
    }

    public function sendOtp(string $phone): array
    {
        $user = User::where('phone', $phone)->whereNotNull('type')->first();

        // Do not reveal whether the phone exists: unknown phones get the same answer
        if ($user && ($user->isStaff() || $this->settings->get('otp_enabled'))) {
            $otp = $this->otp->generate($phone, 'numeric', 4, 10);
            OTPHelper::sendOtp($phone, $otp->token, $user->name);
        } elseif ($user && ! $this->settings->get('otp_enabled')) {
            throw BusinessException::forbidden(__('Sign-in with a code is not available right now.'));
        }

        return ['resend_after' => self::OTP_RESEND_AFTER];
    }

    public function verifyOtp(string $phone, string $code): array
    {
        // A 4-digit code is guessable from many IPs, so wrong codes are also counted per phone.
        // Requesting a new code does not reset the count.
        $key = 'otp-verify:' . $phone;
        if (RateLimiter::tooManyAttempts($key, self::OTP_MAX_WRONG)) {
            throw ValidationException::withMessages(['code' => [__('Too many wrong codes. Try again in :minutes minutes.', [
                'minutes' => (int) ceil(RateLimiter::availableIn($key) / 60),
            ])]]);
        }

        $user   = User::where('phone', $phone)->whereNotNull('type')->first();
        $status = $this->otp->validate($phone, $code);

        if (! $user || ! $status->status) {
            RateLimiter::hit($key, self::OTP_LOCK_SECONDS);
            throw ValidationException::withMessages(['code' => [__('Invalid or expired OTP')]]);
        }

        RateLimiter::clear($key);

        $this->assertActive($user);
        $user->update(['phone_verified_at' => $user->phone_verified_at ?? now()]);

        return [$user, $this->issueToken($user)];
    }

    /**
     * Sends a reset link when the email exists; the answer never reveals it.
     */
    public function forgotPassword(string $email): void
    {
        try {
            Password::sendResetLink(['email' => $email]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function assertActive(User $user): void
    {
        if (! $user->is_active || ! $user->type) {
            throw BusinessException::forbidden(__('Your account is suspended.'));
        }
    }

    private function issueToken(User $user): string
    {
        return $user->createToken('mobile')->plainTextToken;
    }

    public static function publicRoles(): array
    {
        return [UserTypeEnum::TRAINEE->value, UserTypeEnum::GYM->value];
    }
}
