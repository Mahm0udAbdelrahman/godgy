<?php

namespace App\Models;

use App\Enums\GymStaffRoleEnum;
use App\Enums\UserTypeEnum;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, HasApiTokens, HasRoles, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'google_id',
        'firebase_uid',
        'auth_provider',
        'phone',
        'phone_verified_at',
        'image',
        'is_active',
        'fcm_token',
        'email_verified_at',
        'type',
        'locale',
        'country_id',
        'city_id',
        'region_id',
        'height',
        'weight',
        'appearance',
        'qr_token',
    ];

    protected $attributes = [
        'is_active' => true,
        'locale'    => 'ar',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'google_id',
        'firebase_uid',
        'auth_provider',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'password' => 'hashed',
            'type' => UserTypeEnum::class,
            'is_active' => 'boolean',
            'weight' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        // Every app user gets a personal QR token scanned at the gym reception
        static::creating(function (User $user) {
            if ($user->type && ! $user->qr_token) {
                $user->qr_token = Str::random(40);
            }
        });
    }

    public function deviceTokens()
    {
        return $this->hasMany(DeviceToken::class);
    }

    public function wallet()
    {
        return $this->hasOne(Wallet::class);
    }

    public function ownedGyms()
    {
        return $this->hasMany(Gym::class, 'owner_id');
    }

    public function staffMemberships()
    {
        return $this->hasMany(GymStaff::class);
    }

    public function bookings()
    {
        return $this->hasMany(Booking::class, 'trainee_id');
    }

    public function subscriptions()
    {
        return $this->hasMany(Subscription::class, 'trainee_id');
    }

    public function favorites()
    {
        return $this->hasMany(Favorite::class);
    }

    public function tickets()
    {
        return $this->hasMany(SupportTicket::class);
    }

    public function scopeTrainees($query)
    {
        return $query->where('type', UserTypeEnum::TRAINEE->value);
    }

    public function scopeGyms($query)
    {
        return $query->where('type', UserTypeEnum::GYM->value);
    }

    public function city()
    {
        return $this->belongsTo(City::class);
    }

    public function region()
    {
        return $this->belongsTo(Region::class);
    }

    public function country()
    {
        return $this->belongsTo(Country::class);
    }

    public function isTrainee(): bool
    {
        return $this->type === UserTypeEnum::TRAINEE;
    }

    public function isGymOwner(): bool
    {
        return $this->type === UserTypeEnum::GYM;
    }

    /**
     * Whether this user may perform a gym-level permission (StaffPermissionEnum values).
     * Owners can do everything in their own gyms; staff only what was granted to them.
     */
    public function canInGym(Gym $gym, ?string $permission = null): bool
    {
        if ($gym->owner_id === $this->id) {
            return true;
        }

        $membership = $this->membershipIn($gym);

        return $membership && ($permission === null || $membership->hasPermission($permission));
    }

    public function membershipIn(Gym $gym): ?GymStaff
    {
        return $this->staffMemberships->first(fn (GymStaff $s) => $s->gym_id === $gym->id && $s->is_active);
    }

    /**
     * Gyms this owner / staff member can work on.
     */
    public function accessibleGymIds(): array
    {
        return $this->isGymOwner()
            ? $this->ownedGyms()->pluck('id')->all()
            : $this->staffMemberships->where('is_active', true)->pluck('gym_id')->all();
    }

    /**
     * The account whose package (wallet) this owner / staff member works with: the wallet is per owner.
     */
    public function walletOwner(): ?User
    {
        if ($this->isGymOwner()) {
            return $this;
        }

        $membership = $this->staffMemberships->firstWhere('is_active', true);

        return $membership?->gym?->owner;
    }

    public function isStaff(): bool
    {
        return $this->type === UserTypeEnum::STAFF;
    }

    public function staffRoleIn(Gym $gym): ?GymStaffRoleEnum
    {
        return $this->staffMemberships->firstWhere('gym_id', $gym->id)?->role;
    }
}
