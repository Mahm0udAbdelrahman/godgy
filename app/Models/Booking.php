<?php

namespace App\Models;

use App\Enums\BookingStatusEnum;
use App\Enums\PriceTierEnum;
use Illuminate\Database\Eloquent\Model;

class Booking extends Model
{
    protected $fillable = [
        'code', 'trainee_id', 'gym_id', 'branch_id', 'gym_service_id', 'gym_offer_id', 'negotiation_offer_id',
        'booking_date', 'tier', 'window_starts_at', 'window_ends_at', 'price', 'status', 'subscription_id', 'checked_in_at', 'cash_confirmed_at', 'cancelled_at', 'disputed_at', 'dispute_reason',
    ];

    protected $casts = [
        'booking_date' => 'date',
        'tier' => PriceTierEnum::class,
        'status' => BookingStatusEnum::class,
        'price' => 'decimal:2',
        'checked_in_at' => 'datetime',
        'cash_confirmed_at' => 'datetime',
        'disputed_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function trainee()
    {
        return $this->belongsTo(User::class, 'trainee_id')->withTrashed();
    }

    public function gym()
    {
        return $this->belongsTo(Gym::class);
    }

    public function branch()
    {
        return $this->belongsTo(GymBranch::class, 'branch_id');
    }

    public function gymService()
    {
        return $this->belongsTo(GymService::class);
    }

    public function gymOffer()
    {
        return $this->belongsTo(GymOffer::class);
    }

    public function subscription()
    {
        return $this->belongsTo(Subscription::class);
    }

    public function review()
    {
        return $this->hasOne(Rating::class)->where('target', 'gym');
    }

    public function payments()
    {
        return $this->morphMany(CashPayment::class, 'payable');
    }

    public function scopeUpcoming($query)
    {
        return $query->whereIn('status', [BookingStatusEnum::BOOKED, BookingStatusEnum::CHECKED_IN, BookingStatusEnum::CASH_CONFIRMED]);
    }
}
