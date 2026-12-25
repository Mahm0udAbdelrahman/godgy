<?php

namespace App\Models;

use App\Enums\TicketStatusEnum;
use Illuminate\Database\Eloquent\Model;

class SupportTicket extends Model
{
    protected $fillable = ['user_id', 'subject', 'status', 'closed_at'];

    protected $casts = [
        'status' => TicketStatusEnum::class,
        'closed_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function messages()
    {
        return $this->hasMany(TicketMessage::class)->orderBy('id');
    }

    public function lastMessage()
    {
        return $this->hasOne(TicketMessage::class)->latestOfMany();
    }
}
