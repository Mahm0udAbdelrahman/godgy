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
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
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

    public function __construct(private Otp $otp, private SettingService $settings, private WalletService $wallet, private FirebaseTokenVerifier $firebase) {}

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
            $this->wallet->grantSignupCredit($user);
        }
        self::welcome($user);

        return [$user, $this->issueToken($user)];
    }

    /**
     * First sign-in of a new account: how GODGY works, in the bell.
     */
    public static function welcome(User $user): void
    {
        \App\Services\Notifier::users($user, $user->isTrainee() ? 'welcome' : 'welcome_owner', [], ['subject' => $user]);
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
     * Sign in / sign up with the Firebase ID token the app gets after Google sign-in.
     * Users are found by Firebase UID, then by a Google-verified email (linking that account),
     * else created with the app's role. An existing user's role never changes.
     */
    public function google(string $idToken, ?string $role): array
    {
        $claims   = $this->firebase->claims($idToken);
        $uid      = (string) ($claims['sub'] ?? '');
        $email    = Str::lower(trim((string) ($claims['email'] ?? '')));
        $verified = ($claims['email_verified'] ?? false) === true;
        $provider = data_get($claims, 'firebase.sign_in_provider');

        if ($provider !== 'google.com' || $uid === '' || $email === '') {
            throw ValidationException::withMessages(['id_token' => [__('Google sign-in failed. Please try again.')]]);
        }

        $user = User::where('firebase_uid', $uid)->first();

        if (! $user && ($user = User::where('email', $email)->first())) {
            // Dashboard and suspended accounts are refused before anything is linked
            $this->assertActive($user);
            // Linking an existing account by email is only safe when Google verified the address
            if (! $verified) {
                throw ValidationException::withMessages(['email' => [__('This Google email is not verified.')]]);
            }
            $user->forceFill([
                'firebase_uid'      => $uid,
                'google_id'         => $user->google_id ?? $this->googleId($claims),
                'email_verified_at' => $user->email_verified_at ?? now(),
                'image'             => $user->image ?? ($claims['picture'] ?? null),
            ])->save();
        }

        if (! $user) {
            try {
                $user = DB::transaction(function () use ($uid, $email, $verified, $claims, $role) {
                    $user = User::create([
                        'firebase_uid'      => $uid,
                        'auth_provider'     => 'google',
                        'google_id'         => $this->googleId($claims),
                        'name'              => trim((string) ($claims['name'] ?? '')) ?: Str::before($email, '@'),
                        'email'             => $email,
                        'email_verified_at' => $verified ? now() : null,
                        'image'             => $claims['picture'] ?? null,
                        'type'              => $role ?? UserTypeEnum::TRAINEE->value,
                        'locale'            => app()->getLocale(),
                    ]);
                    if ($user->isGymOwner()) {
                        $this->wallet->grantSignupCredit($user);
                    }
                    self::welcome($user);

                    return $user;
                });
            } catch (UniqueConstraintViolationException) {
                // Two first sign-ins at once: the other request created the account
                $user = User::where('firebase_uid', $uid)->firstOrFail();
            }
        }

        $this->assertActive($user);

        return [$user, $this->issueToken($user)];
    }

    private function googleId(array $claims): ?string
    {
        $id = data_get($claims, 'firebase.identities')['google.com'][0] ?? null;

        return $id === null ? null : (string) $id;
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
