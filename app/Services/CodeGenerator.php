<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Short human-friendly codes (booking entry codes, trial passes) and signed QR payloads.
 * Ambiguous characters are excluded from codes.
 */
class CodeGenerator
{
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public static function unique(string $table, string $column, int $length = 6, string $prefix = '', bool $digitsOnly = false): string
    {
        $alphabet = $digitsOnly ? '0123456789' : self::ALPHABET;

        do {
            $code = $prefix;
            for ($i = 0; $i < $length; $i++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
        } while (DB::table($table)->where($column, $code)->exists());

        return $code;
    }

    /**
     * A booking's entry code: 4 digits ("4827"), easy to read out and type. Unique among the
     * gym's open bookings (booked / checked in) only — reception looks a code up within its gym.
     */
    public static function entryCode(int $gymId): string
    {
        $open = fn (string $code) => DB::table('bookings')->where('gym_id', $gymId)->where('code', $code)
            ->whereIn('status', ['booked', 'checked_in'])->exists();

        for ($i = 0; $i < 50; $i++) {
            $code = str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
            if (! $open($code)) {
                return $code;
            }
        }
        // a very busy gym: the first free one
        for ($n = 0; $n <= 9999; $n++) {
            $code = str_pad((string) $n, 4, '0', STR_PAD_LEFT);
            if (! $open($code)) {
                return $code;
            }
        }

        throw new \RuntimeException('No free entry code at this gym.');
    }

    /**
     * "godgy:{type}:{id}:{signature}" — the server verifies the signature before trusting the id.
     */
    public static function qrPayload(string $type, int $id): string
    {
        return "godgy:{$type}:{$id}:" . self::signature($type, $id);
    }

    /**
     * Returns the id of a valid payload of the given type, or null.
     */
    public static function parseQr(string $payload, string $type): ?int
    {
        $parts = explode(':', trim($payload));
        if (count($parts) !== 4 || $parts[0] !== 'godgy' || $parts[1] !== $type || ! ctype_digit($parts[2])) {
            return null;
        }

        $id = (int) $parts[2];

        return hash_equals(self::signature($type, $id), $parts[3]) ? $id : null;
    }

    private static function signature(string $type, int $id): string
    {
        return substr(hash_hmac('sha256', "{$type}:{$id}", (string) config('app.key')), 0, 24);
    }
}
