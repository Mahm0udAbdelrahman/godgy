<?php

namespace App\Models;

use App\Traits\HasTranslation;
use Illuminate\Database\Eloquent\Model;

class TopupPackage extends Model
{
    use HasTranslation;

    protected $fillable = ['name_ar', 'name_en', 'description_ar', 'description_en', 'price', 'credit', 'is_recommended', 'is_active', 'sort'];

    protected $casts = [
        'price' => 'decimal:2',
        'credit' => 'decimal:2',
        'is_active' => 'boolean',
        'is_recommended' => 'boolean',
    ];
}
