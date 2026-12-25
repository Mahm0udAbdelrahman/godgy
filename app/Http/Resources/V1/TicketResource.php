<?php

namespace App\Http\Resources\V1;

use App\Support\ApiFormat as F;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Support ticket (not in the contract; required by the specification).
 */
class TicketResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'         => $this->id,
            'subject'    => $this->subject,
            'status'     => $this->status->value,
            'messages'   => $this->whenLoaded('messages', fn () => $this->messages->map(fn ($m) => [
                'id'         => $m->id,
                'message'    => $m->message,
                'attachment' => F::url($m->attachment),
                'is_admin'   => $m->is_admin,
                'created_at' => F::timestamp($m->created_at),
            ])),
            'last_message' => $this->whenLoaded('lastMessage', fn () => $this->lastMessage?->message),
            'created_at' => F::timestamp($this->created_at),
            'updated_at' => F::timestamp($this->updated_at),
        ];
    }
}
