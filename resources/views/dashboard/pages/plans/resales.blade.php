{{--
    Plans · Resales (read-only)   route: Admin.plans.resales   ?status=&gym_id=
    Controller passes: $sales (paginator), $filters, $gyms, $statuses, $platform (platform fees of completed sales)
--}}
@extends('dashboard.layouts.app')

@section('title', __('Plans'))
@section('subtitle', __('Every resale: buyer, seller, fees and the platform fee'))

@section('content')
    <section class="g-grid g-grid--4" aria-label="{{ __('Summary') }}">
        <div class="g-panel g-kpi">
            <div class="g-kpi__label">{{ __('Platform fees from resales') }}</div>
            <div class="g-kpi__value">{{ egp($platform) }}</div>
        </div>
    </section>

    @include('dashboard.pages.plans._filters', ['route' => 'Admin.plans.resales'])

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
                                @if ($s->status->value === 'completed' && $s->isBookingStyle())
                                    <div class="g-cell-note">{{ $s->seller_paid_at ? __('Seller paid') : __('Seller not paid yet') }}</div>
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
