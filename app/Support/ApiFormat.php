<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Storage;

/**
 * Wire formats of the mobile API contract: integer pounds, ISO-8601 UTC timestamps,
 * YYYY-MM-DD dates, HH:MM times and absolute file URLs.
 */
class ApiFormat
{
    public static function money(mixed $value): ?int
    {
        return $value === null ? null : (int) round((float) $value);
    }

    public static function timestamp(?CarbonInterface $value): ?string
    {
        return $value?->copy()->utc()->format('Y-m-d\TH:i:s\Z');
    }

    public static function date(?CarbonInterface $value): ?string
    {
        return $value?->format('Y-m-d');
    }

    public static function time(?string $value): ?string
    {
        return $value === null ? null : substr($value, 0, 5);
    }

    public static function url(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        return str_starts_with($path, 'http') ? $path : url(Storage::disk('public')->url($path));
    }
}
