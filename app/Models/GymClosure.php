<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GymClosure extends Model
{
    protected $fillable = ['gym_id', 'closed_at', 'opened_at', 'days'];

    protected $casts = [
        'closed_at' => 'datetime',
        'opened_at' => 'datetime',
    ];

    public function gym()
    {
        return $this->belongsTo(Gym::class);
    }
}
