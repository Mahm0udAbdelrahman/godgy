<?php

namespace App\Models;

use App\Enums\GymStatusEnum;
use App\Traits\HasTranslation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Gym extends Model
{
    use HasTranslation, SoftDeletes;

    protected $fillable = [
        'owner_id', 'name_ar', 'name_en', 'description_ar', 'description_en', 'logo', 'cover', 'phone',
        'country_id', 'city_id', 'region_id', 'address', 'lat', 'lng', 'equipment', 'opens_at', 'closes_at', 'daily_capacity',
        'status', 'rejection_reason', 'reviewed_by', 'reviewed_at',
        'is_open', 'freeze_enabled', 'negotiation_enabled', 'sale_enabled', 'offers_enabled', 'rating_avg', 'rating_count',
        'role_permissions', 'submitted_at',
    ];

    protected $casts = [
        'status' => GymStatusEnum::class,
        'reviewed_at' => 'datetime',
        'is_open' => 'boolean',
        'freeze_enabled' => 'boolean',
        'negotiation_enabled' => 'boolean',
        'sale_enabled' => 'boolean',
        'offers_enabled' => 'boolean',
        'equipment' => 'array',
        'rating_avg' => 'decimal:2',
        'role_permissions' => 'array',
        'submitted_at' => 'datetime',
    ];

    public function owner()
    {
        return $this->belongsTo(User::class, 'owner_id')->withTrashed();
    }

    public function country()
    {
        return $this->belongsTo(Country::class);
    }

    public function city()
    {
        return $this->belongsTo(City::class);
    }

    public function region()
    {
        return $this->belongsTo(Region::class);
    }

    public function branches()
    {
        return $this->hasMany(GymBranch::class);
    }

    public function images()
    {
        return $this->hasMany(GymImage::class);
    }

    public function equipmentItems()
    {
        return $this->hasMany(GymEquipment::class);
    }

    public function services()
    {
        return $this->hasMany(GymService::class);
    }

    public function plans()
    {
        return $this->hasMany(SubscriptionPlan::class);
    }

    public function requests()
    {
        return $this->hasMany(GymRequest::class);
    }

    public function mainBranch()
    {
        return $this->hasOne(GymBranch::class)->where('is_main', true);
    }

    public function offers()
    {
        return $this->hasMany(GymOffer::class);
    }

    public function staff()
    {
        return $this->hasMany(GymStaff::class);
    }

    public function closures()
    {
        return $this->hasMany(GymClosure::class);
    }

    public function bookings()
    {
        return $this->hasMany(Booking::class);
    }

    public function subscriptions()
    {
        return $this->hasMany(Subscription::class);
    }

    public function ratings()
    {
        return $this->hasMany(Rating::class)->where('target', 'gym');
    }

    /**
     * Gyms trainees can see: approved, in an active governorate, owner account alive.
     */
    public function scopeVisible($query)
    {
        return $query->where('status', GymStatusEnum::APPROVED)
            ->whereHas('city', fn ($q) => $q->where('is_active', true))
            ->whereHas('owner', fn ($q) => $q->whereNull('deleted_at')->where('is_active', true));
    }

    /**
     * Default permission set of a staff role at this gym (RolePermissions).
     */
    public function rolePermissions(\App\Enums\GymStaffRoleEnum $role): array
    {
        return $this->role_permissions[$role->value] ?? $role->defaultPermissions();
    }

    public function isApproved(): bool
    {
        return $this->status === GymStatusEnum::APPROVED;
    }
}
