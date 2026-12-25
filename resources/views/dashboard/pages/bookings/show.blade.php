{{--
    Booking details   route: Admin.bookings.show
    Controller passes: $booking (with trainee, gym.owner, branch, gymService.service, gymOffer, subscription, payments.receiver, review), $history
--}}
@extends('dashboard.layouts.app')

@php
    use App\Enums\BookingStatusEnum;
    $at = fn ($d) => $d?->format('Y-m-d H:i');
    $trainee = $booking->trainee;
    $gym = $booking->gym;
    $review = $booking->review;
@endphp

@section('title', __('Booking :code', ['code' => $booking->code]))
@section('subtitle', ($gym?->name_ar ?: $gym?->name_en) . ' · ' . $booking->booking_date?->format('Y-m-d'))

@section('topbar-actions')
    <a class="g-btn g-btn--ghost" href="{{ route('Admin.bookings.index') }}">{{ __('Back to bookings') }}</a>
@endsection

@section('content')
    @if ($booking->status === BookingStatusEnum::DISPUTED)
        <div class="g-notice g-notice--warn">
            <strong>{{ __('The trainee disputed this booking') }}</strong>
            @if ($booking->dispute_reason)<div>{{ $booking->dispute_reason }}</div>@endif
        </div>
        @can('bookings-update')
            @php
                $recorded = (int) round((float) ($booking->payments->first()?->amount_received ?? $booking->price));
                $resale   = $booking->sale ? (int) round($booking->sale->buyerTotal()) : null;
            @endphp
            <section class="g-panel" aria-labelledby="settle-title">
                <div class="g-panel__head"><h2 class="g-h2" id="settle-title">{{ __('Settle the dispute') }}</h2></div>
                <div class="g-panel__body g-stack">
                    <p>{{ __('Check with the trainee and the gym first. The booking closes with the amount really paid, the commission is taken on it, and both sides are told.') }}</p>
                    <form method="post" action="{{ route('Admin.bookings.dispute', $booking) }}" class="g-stack" style="gap:12px">
                        @csrf
                        <label for="settle-amount">{{ __('Amount really paid (EGP)') }}</label>
                        <input class="g-input g-ltr" id="settle-amount" name="amount" type="number" min="1" step="1" required
                               value="{{ $resale ?? old('amount', $recorded) }}" @readonly($resale !== null) @error('amount') aria-invalid="true" @enderror>
                        <button class="g-btn g-btn--primary">{{ __('Close with this amount') }}</button>
                    </form>
                    @error('amount')<div class="g-cell-note" role="alert">{{ $message }}</div>@enderror
                    @if ($resale !== null)<div class="g-cell-note">{{ __('A resale is paid in full or not at all.') }}</div>@endif
                    <div class="g-actions">
                        <button type="button" class="g-btn g-btn--ghost"
                                data-action="{{ route('Admin.bookings.dispute', ['booking' => $booking, 'amount' => 0]) }}"
                                data-confirm="{{ __('Cancel this booking as not paid? A plan bought with it will not start.') }}"
                                data-confirm-title="{{ __('Nothing was paid') }}"
                                data-done="{{ __('Booking cancelled — both sides were told.') }}"
                                data-failed="{{ __('Couldn’t settle the dispute. Try again.') }}"
                                data-reload>{{ __('Nothing was paid') }}</button>
                    </div>
                </div>
            </section>
        @endcan
    @endif

    <div class="g-grid g-grid--2">
        <section class="g-panel g-panel--flush" aria-labelledby="booking-title">
            <div class="g-panel__head">
                <h2 class="g-h2" id="booking-title">{{ __('Booking details') }}</h2>
                <span class="g-tag {{ status_tag($booking->status) }}">{{ $booking->status->adminLabel() }}</span>
            </div>
            <div class="g-table-wrap">
                <table class="g-table g-facts">
                    <tbody>
                        <x-dashboard.fact :label="__('Code')" class="g-ltr">{{ $booking->code }}</x-dashboard.fact>
                        <x-dashboard.fact :label="__('Service')">
                            {{ $booking->itemName() }}
                            @if ($booking->gymOffer)<span class="g-tag">{{ __('Offer') }}</span>@endif
                        </x-dashboard.fact>
                        <x-dashboard.fact :label="__('Date')" class="g-ltr">{{ $booking->booking_date?->format('Y-m-d') }}</x-dashboard.fact>
                        <x-dashboard.fact :label="__('Window')">{{ $booking->tier?->label() }} · <span class="g-ltr">{{ $booking->windowLabel() }}</span></x-dashboard.fact>
                        <x-dashboard.fact :label="__('Price')" class="is-money">{{ egp($booking->price) }}</x-dashboard.fact>
                        <x-dashboard.fact :label="__('Negotiated price')">{{ $booking->negotiation_offer_id ? __('Yes') : __('No') }}</x-dashboard.fact>
                        <x-dashboard.fact :label="__('Booked at')" class="g-ltr">{{ $at($booking->created_at) ?? '—' }}</x-dashboard.fact>
                        <x-dashboard.fact :label="__('Checked in at')" class="g-ltr">{{ $at($booking->checked_in_at) ?? '—' }}</x-dashboard.fact>
                        <x-dashboard.fact :label="__('Cash confirmed at')" class="g-ltr">{{ $at($booking->cash_confirmed_at) ?? '—' }}</x-dashboard.fact>
                        @if ($booking->cancelled_at)
                            <x-dashboard.fact :label="__('Cancelled at')" class="g-ltr">{{ $at($booking->cancelled_at) }}</x-dashboard.fact>
                        @endif
                        @if ($booking->disputed_at)
                            <x-dashboard.fact :label="__('Disputed at')" class="g-ltr">{{ $at($booking->disputed_at) }}</x-dashboard.fact>
                        @endif
                        @if ($booking->dispute_resolved_at)
                            <x-dashboard.fact :label="__('Dispute settled at')" class="g-ltr">{{ $at($booking->dispute_resolved_at) }}</x-dashboard.fact>
                            <x-dashboard.fact :label="__('Settled amount')" class="is-money">{{ egp($booking->dispute_settled_amount) }}</x-dashboard.fact>
                        @endif
                    </tbody>
                </table>
            </div>
        </section>

        <div class="g-stack">
            <section class="g-panel g-panel--flush" aria-labelledby="trainee-title">
                <div class="g-panel__head">
                    <h2 class="g-h2" id="trainee-title">{{ __('Trainee') }}</h2>
                    @if ($trainee && ! $trainee->trashed())
                        @can('trainees-show')
                            <a href="{{ route('Admin.trainees.show', $trainee) }}">{{ __('Open profile') }}</a>
                        @endcan
                    @endif
                </div>
                <div class="g-table-wrap">
                    <table class="g-table g-facts">
                        <tbody>
                            <x-dashboard.fact :label="__('Name')">
                                {{ $trainee?->name ?? '—' }}
                                @if ($trainee?->trashed())<span class="g-tag g-tag--danger">{{ __('Deleted') }}</span>@endif
                            </x-dashboard.fact>
                            <x-dashboard.fact :label="__('Phone')" class="g-ltr">{{ $trainee?->phone ?: '—' }}</x-dashboard.fact>
                            <x-dashboard.fact :label="__('Email')" class="g-ltr">{{ $trainee?->email ?: '—' }}</x-dashboard.fact>
                            <x-dashboard.fact :label="__('Subscription')">
                                @if ($sub = $booking->subscription)
                                    <span class="g-tag {{ status_tag($sub->status) }}">{{ $sub->status?->label() }}</span>
                                    <span class="g-muted g-ltr">{{ $sub->starts_at?->format('Y-m-d') }} → {{ $sub->ends_at?->format('Y-m-d') }}</span>
                                @else
                                    {{ __('Single visit') }}
                                @endif
                            </x-dashboard.fact>
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="g-panel g-panel--flush" aria-labelledby="gym-title">
                <div class="g-panel__head">
                    <h2 class="g-h2" id="gym-title">{{ __('Gym') }}</h2>
                    @if ($gym)
                        @can('gym_requests-index')
                            <a href="{{ route('Admin.gym_requests.show', $gym) }}">{{ __('Open gym') }}</a>
                        @endcan
                    @endif
                </div>
                <div class="g-table-wrap">
                    <table class="g-table g-facts">
                        <tbody>
                            <x-dashboard.fact :label="__('Gym')">{{ $gym?->name_ar ?: $gym?->name_en ?: '—' }}</x-dashboard.fact>
                            <x-dashboard.fact :label="__('Branch')">{{ $booking->branch?->name ?? '—' }}</x-dashboard.fact>
                            <x-dashboard.fact :label="__('Owner')">
                                {{ $gym?->owner?->name ?? '—' }}
                                @if ($gym?->owner?->phone) · <span class="g-ltr">{{ $gym->owner->phone }}</span>@endif
                            </x-dashboard.fact>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </div>

    <div class="g-grid g-grid--2">
        <section class="g-panel g-panel--flush" aria-labelledby="payments-title">
            <div class="g-panel__head"><h2 class="g-h2" id="payments-title">{{ __('Cash payments') }}</h2></div>
            <div class="g-table-wrap">
                <table class="g-table">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('Amount') }}</th>
                            <th scope="col">{{ __('Received') }}</th>
                            <th scope="col">{{ __('Commission') }}</th>
                            <th scope="col">{{ __('Received by') }}</th>
                            <th scope="col">{{ __('Status') }}</th>
                            <th scope="col">{{ __('Time') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($booking->payments as $p)
                            <tr>
                                <td class="is-money">{{ egp($p->amount) }}</td>
                                <td class="is-money">{{ $p->amount_received !== null ? egp($p->amount_received) : '—' }}</td>
                                <td class="is-commission">{{ egp($p->commission_amount) }}</td>
                                <td>{{ $p->receiver?->name ?? '—' }}</td>
                                <td><span class="g-tag {{ status_tag($p->status) }}">{{ $p->status?->label() }}</span></td>
                                <td class="g-muted g-ltr">{{ admin_time($p->created_at) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6"><div class="g-empty">{{ __('No cash recorded for this booking yet.') }}</div></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="g-panel" aria-labelledby="review-title">
            <div class="g-panel__head"><h2 class="g-h2" id="review-title">{{ __('Trainee review of the gym') }}</h2></div>
            <div class="g-panel__body">
                @if ($review)
                    @php $stars = (int) $review->stars; @endphp
                    <div class="g-stars" role="img" aria-label="{{ __(':n of 5 stars', ['n' => $stars]) }}">
                        {{ str_repeat('★', $stars) }}<span class="g-stars__off">{{ str_repeat('★', 5 - $stars) }}</span>
                    </div>
                    @if ($review->tags)
                        <div class="g-chips">
                            @foreach ($review->tags as $tag)<span class="g-chip">{{ __("enums.$tag") }}</span>@endforeach
                        </div>
                    @endif
                    @if ($review->comment)<p>{{ $review->comment }}</p>@endif
                @else
                    <div class="g-empty">{{ __('Not reviewed yet.') }}</div>
                @endif
            </div>
        </section>
    </div>

    <section class="g-panel g-panel--flush" aria-labelledby="history-title">
        <div class="g-panel__head"><h2 class="g-h2" id="history-title">{{ __('Other bookings by this trainee at this gym') }}</h2></div>
        <div class="g-table-wrap">
            <table class="g-table">
                <tbody>
                    @forelse ($history as $h)
                        <tr>
                            <td class="g-ltr g-muted">{{ $h->code }}</td>
                            <td>{{ $h->itemName() }}</td>
                            <td class="g-ltr">{{ $h->booking_date?->format('Y-m-d') }}</td>
                            <td class="is-money">{{ egp($h->price) }}</td>
                            <td><span class="g-tag {{ status_tag($h->status) }}">{{ $h->status->adminLabel() }}</span></td>
                            <td><a class="g-btn g-btn--ghost g-btn--sm" href="{{ route('Admin.bookings.show', $h) }}">{{ __('Details') }}</a></td>
                        </tr>
                    @empty
                        <tr><td><div class="g-empty">{{ __('First booking at this gym.') }}</div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection
