<?php

namespace App\Models;

use App\Enums\TopupStatusEnum;
use App\Enums\TransferMethodEnum;
use Illuminate\Database\Eloquent\Model;

class TopupRequest extends Model
{
    protected $fillable = [
        'user_id', 'topup_package_id', 'amount', 'credit', 'method', 'transfer_reference', 'sender_phone', 'receipt',
        'status', 'admin_note', 'reviewed_by', 'reviewed_at',
    ];

    protected $casts = [
        'status' => TopupStatusEnum::class,
        'method' => TransferMethodEnum::class,
        'amount' => 'decimal:2',
        'credit' => 'decimal:2',
        'reviewed_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function package()
    {
        return $this->belongsTo(TopupPackage::class, 'topup_package_id');
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
