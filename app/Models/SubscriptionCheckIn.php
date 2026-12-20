<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One day the trainee checked in on a plan ("check in today" in My plan).
 */
class SubscriptionCheckIn extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['subscription_id', 'trainee_id', 'gym_id', 'check_in_date'];

    protected $casts = ['check_in_date' => 'date'];

    public function subscription()
    {
        return $this->belongsTo(Subscription::class);
    }
}
