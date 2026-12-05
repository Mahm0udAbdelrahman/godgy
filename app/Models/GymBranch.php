<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GymBranch extends Model
{
    protected $fillable = ['gym_id', 'name', 'is_main', 'phone', 'city_id', 'region_id', 'address', 'lat', 'lng', 'is_active'];

    protected $casts = ['is_active' => 'boolean', 'is_main' => 'boolean'];

    public function staff()
    {
        return $this->hasMany(GymStaff::class, 'branch_id');
    }

    public function gym()
    {
        return $this->belongsTo(Gym::class);
    }

    public function city()
    {
        return $this->belongsTo(City::class);
    }

    public function region()
    {
        return $this->belongsTo(Region::class);
    }
}
