<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A trainee the gym blocked from the Orders tab: no new bookings or membership requests at this gym.
 */
class GymBlock extends Model
{
    protected $fillable = ['gym_id', 'trainee_id', 'blocked_by'];

    public function gym()
    {
        return $this->belongsTo(Gym::class);
    }

    public function trainee()
    {
        return $this->belongsTo(User::class, 'trainee_id')->withTrashed();
    }

    public static function exists(int $gymId, int $traineeId): bool
    {
        return static::where('gym_id', $gymId)->where('trainee_id', $traineeId)->exists();
    }
}
