<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CheckIn extends Model
{
    protected $fillable = ['gym_id', 'branch_id', 'trainee_id', 'booking_id', 'subscription_id', 'subscription_sale_id', 'checked_in_by', 'method'];

    public function gym()
    {
        return $this->belongsTo(Gym::class);
    }

    public function trainee()
    {
        return $this->belongsTo(User::class, 'trainee_id')->withTrashed();
    }

    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }

    public function subscription()
    {
        return $this->belongsTo(Subscription::class);
    }

    public function ratings()
    {
        return $this->hasMany(Rating::class);
    }
}
