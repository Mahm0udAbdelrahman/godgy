<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One FCM registration token (one phone) of an account. A token that moves to another
 * account is re-assigned, never duplicated (unique token_hash).
 */
class DeviceToken extends Model
{
    protected $fillable = ['user_id', 'token', 'token_hash', 'platform', 'locale', 'sanctum_token_id', 'last_seen_at'];

    protected $casts = ['last_seen_at' => 'datetime'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public static function hashOf(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * Saves (or moves) a token to the account, in the language the app runs in.
     */
    public static function register(User $user, string $token, ?string $platform, string $locale, ?int $sanctumTokenId): self
    {
        return static::updateOrCreate(['token_hash' => static::hashOf($token)], [
            'user_id'          => $user->id,
            'token'            => $token,
            'platform'         => $platform,
            'locale'           => $locale === 'en' ? 'en' : 'ar',
            'sanctum_token_id' => $sanctumTokenId,
            'last_seen_at'     => now(),
        ]);
    }

    /**
     * Drops tokens FCM reported as unregistered / invalid.
     */
    public static function forget(array $tokens): void
    {
        if ($tokens) {
            static::whereIn('token_hash', array_map([static::class, 'hashOf'], $tokens))->delete();
        }
    }
}
