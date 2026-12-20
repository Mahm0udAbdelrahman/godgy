<?php

namespace App\Models;

use App\Enums\ServiceKindEnum;
use App\Traits\HasPriceTiers;
use Illuminate\Database\Eloquent\Model;

/**
 * Any sellable item of a gym. kind = monthly / quarterly makes it a subscription
 * (see SubscriptionPlan, which reads the same table).
 */
class GymService extends Model
{
    use HasPriceTiers;

    protected $table = 'gym_services';

    protected $fillable = [
        'gym_id', 'service_id', 'kind', 'name', 'legacy_name', 'duration_days', 'description', 'max_attendance', 'discount_percent',
        'is_active', 'negotiation_enabled', 'min_accepted_price',
    ];

    protected $casts = [
        'kind' => ServiceKindEnum::class,
        'discount_percent' => 'decimal:2',
        'min_accepted_price' => 'decimal:2',
        'is_active' => 'boolean',
        'negotiation_enabled' => 'boolean',
    ];

    /**
     * Plans and services share one morph type so price tiers and negotiation offers
     * are found whichever model loads the row.
     */
    public function getMorphClass()
    {
        return 'gym_service';
    }

    public function gym()
    {
        return $this->belongsTo(Gym::class);
    }

    public function service()
    {
        return $this->belongsTo(Service::class);
    }

    public function displayName(): string
    {
        $catalogName = (string) $this->service?->translated('name');
        if (! $this->name) {
            return $catalogName;
        }
        // a name that is just the catalog's (either language) follows the app language too
        if ($this->service && in_array($this->name, [$this->service->name_en, $this->service->name_ar], true)) {
            return $catalogName;
        }

        // common English names typed by owners / seeded, translated through lang/{locale}.json
        return __($this->name);
    }

    public function isSubscription(): bool
    {
        return $this->kind?->isSubscription() ?? false;
    }

    /**
     * A service works only when both the admin switch and the owner switch are on.
     */
    public function scopeAvailable($query)
    {
        return $query->where('is_active', true)
            ->whereHas('service', fn ($q) => $q->where('is_visible', true));
    }

    public function isAvailable(): bool
    {
        return $this->is_active && $this->service?->is_visible;
    }
}
