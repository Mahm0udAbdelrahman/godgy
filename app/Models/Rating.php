<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Rating extends Model
{
    protected $fillable = ['check_in_id', 'booking_id', 'gym_id', 'trainee_id', 'rater_id', 'target', 'stars', 'tags', 'comment'];

    protected $casts = ['tags' => 'array'];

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

    public function rater()
    {
        return $this->belongsTo(User::class, 'rater_id')->withTrashed();
    }
}
