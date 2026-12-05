<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SendNotification extends Model
{
    protected $fillable = ['audience', 'title_ar', 'title_en', 'body_ar', 'body_en', 'recipients', 'sent_by'];

    public function sender()
    {
        return $this->belongsTo(User::class, 'sent_by');
    }
}
