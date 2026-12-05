<?php

namespace App\Models;

use App\Traits\HasTranslation;
use Illuminate\Database\Eloquent\Model;

class EquipmentTemplate extends Model
{
    use HasTranslation;

    protected $fillable = ['name_ar', 'name_en', 'image'];
}
