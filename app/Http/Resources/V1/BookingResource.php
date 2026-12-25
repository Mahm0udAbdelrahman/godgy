<?php

namespace App\Http\Resources\V1;

use App\Enums\BookingStatusEnum;
use App\Enums\CashPaymentStatusEnum;
use App\Services\CodeGenerator;
use App\Support\ApiFormat as F;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Contract §3.12 Booking.
 */
class BookingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $pendingCash = null;
        if ($this->status === BookingStatusEnum::CASH_CONFIRMED) {
            $payment     = $this->payments->where('status', CashPaymentStatusEnum::PENDING)->sortByDesc('id')->first();
            $pendingCash = F::money($payment?->amount_received ?? $payment?->amount ?? $this->price);
        }

        return [
            'id'                  => $this->id,
            'code'                => $this->code,
            'qr_payload'          => CodeGenerator::qrPayload('booking', $this->id),
            'gym_id'              => $this->gym_id,
            'gym_name'            => $this->gym?->translated('name'),
            'service_id'          => $this->gym_service_id,
            'service_name'        => $this->resale_trial_id ? __('Trial visit') : ($this->gymOffer?->title ?? $this->gymService?->displayName()),
            'window'              => $this->tier?->value,
            'date'                => F::date($this->booking_date),
            'from'                => F::time($this->window_starts_at),
            'to'                  => F::time($this->window_ends_at),
            'amount'              => F::money($this->price),
            // visit | plan (buys a plan) | resale (takes over a plan from the market; listing_id)
            // | trial (a free trial visit of a listed plan)
            'kind'                => match (true) {
                (bool) $this->resale_trial_id      => 'trial',
                (bool) $this->subscription_sale_id => 'resale',
                (bool) $this->subscription_id      => 'plan',
                default                            => 'visit',
            },
            'listing_id'          => $this->subscription_sale_id ?? $this->trial?->subscription_sale_id,
            'status'              => $this->status === BookingStatusEnum::EXPIRED ? BookingStatusEnum::CANCELLED->value : $this->status->value,
            'pending_cash_amount' => $pendingCash,
            'booked_at'           => F::timestamp($this->created_at),
            'checked_in_at'       => F::timestamp($this->checked_in_at),
            'cash_confirmed_at'   => F::timestamp($this->cash_confirmed_at),
            // an admin settled the disputed amount: what was really paid (0 = nothing, the booking is cancelled)
            'settled_amount'      => $this->dispute_settled_amount,
            'is_reviewed'         => $this->relationLoaded('review') ? (bool) $this->review : $this->review()->exists(),
        ];
    }
}
