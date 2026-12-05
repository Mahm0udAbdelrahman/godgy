<?php

namespace App\Models;

use App\Traits\HasTranslation;
use Illuminate\Database\Eloquent\Model;

/**
 * Admin service catalog. commission_rate (percent) applies to all gyms and
 * is_visible is the admin visibility switch for all gyms at once.
 */
class Service extends Model
{
    use HasTranslation;

    protected $fillable = ['key', 'name_ar', 'name_en', 'description_ar', 'description_en', 'icon', 'kind', 'commission_rate', 'is_visible', 'sort'];

    protected $casts = [
        'commission_rate' => 'decimal:2',
        'is_visible' => 'boolean',
        'kind' => \App\Enums\ServiceKindEnum::class,
    ];

    protected static function booted(): void
    {
        // Every catalog entry is a service template the owner app refers to by key
        static::creating(function (Service $service) {
            if (! $service->key) {
                $base = \Illuminate\Support\Str::slug((string) $service->name_en, '_') ?: 'service';
                $key  = $base;
                for ($i = 2; static::where('key', $key)->exists(); $i++) {
                    $key = "{$base}_{$i}";
                }
                $service->key = $key;
            }
        });
    }

    public function gymServices()
    {
        return $this->hasMany(GymService::class);
    }
}
