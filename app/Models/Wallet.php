<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Prepaid credit package of a gym owner. Never update balance directly:
 * use App\Services\WalletService so every movement is written to the ledger.
 */
class Wallet extends Model
{
    protected $fillable = ['user_id', 'balance', 'low_balance_notified_at'];

    protected $casts = [
        'balance' => 'decimal:2',
        'low_balance_notified_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function transactions()
    {
        return $this->hasMany(WalletTransaction::class);
    }
}
