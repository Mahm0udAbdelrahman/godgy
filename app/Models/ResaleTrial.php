<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One trial visit of a resale listing by one buyer (TrialPass).
 */
class ResaleTrial extends Model
{
    protected $fillable = ['subscription_sale_id', 'buyer_id', 'code', 'used_at'];

    protected $casts = ['used_at' => 'datetime'];

    public function sale()
    {
        return $this->belongsTo(SubscriptionSale::class, 'subscription_sale_id');
    }

    public function buyer()
    {
        return $this->belongsTo(User::class, 'buyer_id')->withTrashed();
    }
}
