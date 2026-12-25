{{--
    Plans · Resales   route: Admin.plans.resales   ?status=&gym_id=&payout=open|disputed
    Read-only, except settling a seller's payout (bookings-update)
    Controller passes: $sales (paginator), $filters, $gyms, $statuses, $platform (platform fees of completed sales)
--}}
@use('App\Enums\SellerPayoutStatusEnum')
@extends('dashboard.layouts.app')

@section('title', __('Plans'))
@section('subtitle', __('Every resale: buyer, seller, fees and the platform fee'))

@section('content')
    <section class="g-grid g-grid--4" aria-label="{{ __('Summary') }}">
        <div class="g-panel g-kpi">
            <div class="g-kpi__label">{{ __('Platform fees from resales') }}</div>
            <div class="g-kpi__value">{{ egp($platform) }}</div>
        </div>
        <div class="g-panel g-kpi">
            <div class="g-kpi__label">{{ __('Open seller payouts') }}</div>
            <div class="g-kpi__value">{{ $payoutsOpen }}</div>
        </div>
        <div class="g-panel g-kpi">
            <div class="g-kpi__label">{{ __('Disputed payouts') }}</div>
            <div class="g-kpi__value">{{ $payoutsDisputed }}</div>
        </div>
    </section>

    @include('dashboard.pages.plans._filters', ['route' => 'Admin.plans.resales', 'extra' => ['name' => 'payout', 'label' => __('Seller payout'),
        'options' => ['open' => __('Not confirmed yet'), 'disputed' => __('Disputed payouts')]]])

    <section class="g-panel g-panel--flush" aria-labelledby="resales-title">
        <div class="g-panel__head g-panel__head--wrap">
            <h2 class="g-h2" id="resales-title">{{ __('Resales') }} ({{ $sales->total() }})</h2>
            @include('dashboard.pages.plans._tabs', ['current' => 'resales'])
        </div>
        <div class="g-table-wrap">
            <table class="g-table">
                <thead>
                    <tr>
                        <th scope="col">#</th>
                        <th scope="col">{{ __('Gym') }}</th>
                        <th scope="col">{{ __('Seller') }}</th>
                        <th scope="col">{{ __('Buyer') }}</th>
                        <th scope="col">{{ __('Price') }}</th>
                        <th scope="col">{{ __('Buyer fee') }}</th>
                        <th scope="col">{{ __('Seller fee') }}</th>
                        <th scope="col">{{ __('Platform fee') }}</th>
                        <th scope="col">{{ __('Status') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($sales as $s)
                        <tr>
                            <td class="g-ltr g-muted">{{ $s->id }}</td>
                            <td>{{ $s->gym?->name_ar ?: $s->gym?->name_en }}</td>
                            <td>{{ $s->seller?->name ?? '—' }}</td>
                            <td>{{ $s->buyer?->name ?? '—' }}</td>
                            <td class="is-money">
                                {{ egp($s->agreed_price ?? $s->app_price) }}
                                @if ($s->agreed_price !== null && (float) $s->agreed_price !== (float) $s->app_price)<div class="g-cell-note">{{ __('Asked') }} {{ egp($s->app_price) }}</div>@endif
                            </td>
                            <td class="is-money">{{ $s->buyer_id ? egp($s->buyer_fee) : '—' }}</td>
                            <td class="is-money">{{ $s->buyer_id ? egp($s->seller_fee) : '—' }}</td>
                            <td class="is-money">
                                @if ($s->isBookingStyle()) {{ egp($s->platform_fee) }} @elseif ($s->buyer_id) {{ egp($s->buyer_fee) }}<div class="g-cell-note">{{ __('Old steps') }}</div> @else — @endif
                            </td>
                            <td>
                                <span class="g-tag {{ status_tag($s->status) }}">{{ $s->status->label() }}</span>
                                @if ($payout = $s->payoutStatus())
                                    <div class="g-cell-note">{{ $payout->label() }}@if ($s->seller_paid_at) · <span class="g-ltr">{{ admin_time($s->seller_paid_at) }}</span>@elseif ($payout === SellerPayoutStatusEnum::DISPUTED) · {{ __('Seller not paid yet') }}@endif</div>
                                    @if ($payout === SellerPayoutStatusEnum::DISPUTED && $s->payout_dispute_reason)<div class="g-cell-note">“{{ $s->payout_dispute_reason }}”</div>@endif
                                    @if ($s->payout_received_amount && $s->seller_confirmed_at === null)<div class="g-cell-note">{{ __('Got :got of :net — :owed left', ['got' => egp($s->payout_received_amount), 'net' => egp($s->sellerNet()), 'owed' => egp($s->sellerOwed())]) }}</div>@endif
                                    @if (in_array($payout, [SellerPayoutStatusEnum::DISPUTED, SellerPayoutStatusEnum::AWAITING_SELLER], true))
                                        @can('bookings-update')
                                            @php($net = egp($s->sellerNet()))
                                            <div class="g-actions">
                                                <button type="button" class="g-btn g-btn--primary g-btn--sm"
                                                        data-action="{{ route('Admin.plans.resales.payout', ['sale' => $s, 'paid' => 1]) }}"
                                                        data-confirm="{{ __('Close this sale as paid? Only if you checked that :seller got :amount.', ['seller' => $s->seller?->name, 'amount' => $net]) }}"
                                                        data-confirm-title="{{ __('Seller was paid') }}"
                                                        data-done="{{ __('Settled as paid — the sale is closed.') }}"
                                                        data-failed="{{ __('Couldn’t settle the payout. Try again.') }}"
                                                        data-reload>{{ __('Seller was paid') }}</button>
                                                <button type="button" class="g-btn g-btn--ghost g-btn--sm"
                                                        data-action="{{ route('Admin.plans.resales.payout', ['sale' => $s, 'paid' => 0]) }}"
                                                        data-confirm="{{ __('Send it back to :gym to pay :seller :amount?', ['gym' => $s->gym?->name_ar ?: $s->gym?->name_en, 'seller' => $s->seller?->name, 'amount' => egp($s->sellerOwed())]) }}"
                                                        data-confirm-title="{{ __("Seller wasn't paid") }}"
                                                        data-done="{{ __('Back to the gym — it must pay the seller.') }}"
                                                        data-failed="{{ __('Couldn’t settle the payout. Try again.') }}"
                                                        data-reload>{{ __("Seller wasn't paid") }}</button>
                                            </div>
                                        @endcan
                                    @endif
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="9"><div class="g-empty"><strong>{{ __('No resales here') }}</strong>{{ __('Resales appear here as soon as a trainee lists a plan.') }}</div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($sales->hasPages())
            <div class="g-pager-row">{!! $sales->links('pagination::bootstrap-5') !!}</div>
        @endif
    </section>
@endsection
