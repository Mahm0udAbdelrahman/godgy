<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GymEquipment extends Model
{
    protected $table = 'gym_equipment';

    protected $fillable = ['gym_id', 'equipment_template_id', 'name', 'quantity', 'image'];

    public function gym()
    {
        return $this->belongsTo(Gym::class);
    }

    public function template()
    {
        return $this->belongsTo(EquipmentTemplate::class, 'equipment_template_id');
    }
}
