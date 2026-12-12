<?php

namespace App\Models;

use App\Traits\HasTranslation;
use Illuminate\Database\Eloquent\Model;

class Country extends Model
{
    use HasTranslation;

    protected $fillable = ['name_ar', 'name_en', 'code', 'currency', 'phone_code', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function cities()
    {
        return $this->hasMany(City::class);
    }
}
