<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GymImage extends Model
{
    protected $fillable = ['gym_id', 'path'];

    public function gym()
    {
        return $this->belongsTo(Gym::class);
    }
}
