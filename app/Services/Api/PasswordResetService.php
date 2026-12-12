<?php

namespace App\Services\Api;

use App\Models\User;
use App\Notifications\PasswordResetCode;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Forgot password (§4.1): three calls on one screen.
 *  1. send()   emails a 6-digit code; an unknown email gets 422 on `email`.
 *  2. verify() checks the code and answers a one-use reset_token.
 *  3. reset()  sets the password with email + code + reset_token; it does not sign in.
 *
 * Codes and tokens are stored hashed in the cache, keyed by the email, for CODE_TTL seconds.
 */
class PasswordResetService
{
    public const RESEND_AFTER = 60;

    public const CODE_TTL = 900;

    public const MAX_WRONG = 5;

    public const LOCK_SECONDS = 900;

    /**
     * @return array{resend_after: int}
     */
    public function send(string $email): array
    {
        $email = $this->normalize($email);

        // Product decision: tell the user when no account has this email (checked before the
        // resend limit, so a typo does not make them wait). The route's IP throttle limits probing.
        $user = $this->user($email);
        if (! $user) {
            throw ValidationException::withMessages(['email' => [__('No account uses this email.')]]);
        }

        // One email per RESEND_AFTER seconds
        $sendKey = 'pwd-reset-send:' . $email;
        if (RateLimiter::tooManyAttempts($sendKey, 1)) {
            throw new ThrottleRequestsException(
                __('Please wait before asking for another code.'),
                null,
                ['Retry-After' => RateLimiter::availableIn($sendKey)],
            );
        }
        RateLimiter::hit($sendKey, self::RESEND_AFTER);

        $code = (string) random_int(100000, 999999);
        Cache::put($this->key($email), ['code' => Hash::make($code), 'reset_token' => null], self::CODE_TTL);

        try {
            $user->notify((new PasswordResetCode($code, (int) (self::CODE_TTL / 60)))->locale(app()->getLocale()));
        } catch (\Throwable $e) {
            report($e);
        }

        return ['resend_after' => self::RESEND_AFTER];
    }

    /**
     * @return array{reset_token: string}
     */
    public function verify(string $email, string $code): array
    {
        $email = $this->normalize($email);
        $entry = $this->checkCode($email, $code);

        $resetToken = Str::random(64);
        $entry['reset_token'] = Hash::make($resetToken);
        Cache::put($this->key($email), $entry, self::CODE_TTL);

        return ['reset_token' => $resetToken];
    }

    public function reset(string $email, string $code, string $resetToken, string $password): void
    {
        $email = $this->normalize($email);
        $entry = $this->checkCode($email, $code);

        if (empty($entry['reset_token']) || ! Hash::check($resetToken, $entry['reset_token'])) {
            throw ValidationException::withMessages(['reset_token' => [__('This reset session has expired. Ask for a new code.')]]);
        }

        $user = $this->user($email);
        if (! $user) {
            throw ValidationException::withMessages(['reset_token' => [__('This reset session has expired. Ask for a new code.')]]);
        }

        // One use: the code and token die with the new password, and every signed-in device is signed out.
        Cache::forget($this->key($email));
        $user->update(['password' => $password]);
        $user->tokens()->delete();
    }

    /**
     * Wrong codes are counted per email; 5 wrong codes lock it for 15 minutes.
     */
    private function checkCode(string $email, string $code): array
    {
        $wrongKey = 'pwd-reset-verify:' . $email;
        if (RateLimiter::tooManyAttempts($wrongKey, self::MAX_WRONG)) {
            throw ValidationException::withMessages(['code' => [__('Too many wrong codes. Try again in :minutes minutes.', [
                'minutes' => (int) ceil(RateLimiter::availableIn($wrongKey) / 60),
            ])]]);
        }

        $entry = Cache::get($this->key($email));
        if (! is_array($entry) || ! Hash::check($code, $entry['code'])) {
            RateLimiter::hit($wrongKey, self::LOCK_SECONDS);
            throw ValidationException::withMessages(['code' => [__('The code is wrong or has expired.')]]);
        }

        RateLimiter::clear($wrongKey);

        return $entry;
    }

    private function user(string $email): ?User
    {
        return User::where('email', $email)->whereNotNull('type')->first();
    }

    private function key(string $email): string
    {
        return 'pwd-reset:' . sha1($email);
    }

    private function normalize(string $email): string
    {
        return Str::lower(trim($email));
    }
}
