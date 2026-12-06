<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A trainee asking to join a gym (`membership` request of the Orders tab).
 * Status: pending → active (the gym accepted) | rejected.
 */
class GymMembership extends Model
{
    public const PENDING = 'pending';
    public const ACTIVE = 'active';
    public const REJECTED = 'rejected';

    protected $fillable = ['gym_id', 'trainee_id', 'status', 'handled_at'];

    protected $casts = ['handled_at' => 'datetime'];

    public function gym()
    {
        return $this->belongsTo(Gym::class);
    }

    public function trainee()
    {
        return $this->belongsTo(User::class, 'trainee_id')->withTrashed();
    }
}
