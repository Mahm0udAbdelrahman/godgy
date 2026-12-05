{{-- A1 · Overview (GODGY admin template) — data from HomeController@index --}}
@extends('dashboard.layouts.app')

@section('title', __('Overview'))
@section('subtitle', now()->translatedFormat('l, j F Y'))

@section('content')
    @php
        $pct = fn ($n) => ($n >= 0 ? '+' : '−').abs($n).'%';
        $maxDay = max(1, max(array_column($commissionWeek, 'amount')));
        $me = auth()->user();
        $queueLinks = [
            ['count' => $queues['gyms_pending'],   'label' => __('Gyms awaiting approval'),  'route' => 'Admin.gym_requests.index', 'params' => ['status' => \App\Enums\GymStatusEnum::PENDING->value], 'can' => 'gym_requests-index'],
            ['count' => $queues['topups_pending'], 'label' => __('Package top-up requests'), 'route' => 'Admin.topups.index',       'params' => ['status' => \App\Enums\TopupStatusEnum::PENDING->value], 'can' => 'topups-index'],
            ['count' => $queues['ads_pending'],    'label' => __('Ads awaiting publishing'), 'route' => 'Admin.marketing_ads.index', 'params' => [], 'can' => 'marketing_ads-index'],
            ['count' => $queues['tickets_open'],   'label' => __('Open support tickets'),    'route' => 'Admin.tickets.index',      'params' => [], 'can' => 'tickets-index'],
        ];
    @endphp

    <section class="g-grid g-grid--4" aria-label="{{ __('Key numbers') }}">
        <div class="g-panel g-kpi">
            <div class="g-kpi__label">{{ __('Approved gyms') }}</div>
            <div class="g-kpi__value">{{ number_format($kpis['approved_gyms']['value']) }}</div>
            <div class="g-kpi__delta">{{ __(':n this week', ['n' => '+'.$kpis['approved_gyms']['delta_week']]) }}</div>
        </div>
        <div class="g-panel g-kpi">
            <div class="g-kpi__label">{{ __('Trainees') }}</div>
            <div class="g-kpi__value">{{ number_format($kpis['trainees']['value']) }}</div>
            <div class="g-kpi__delta">{{ __(':n this week', ['n' => '+'.number_format($kpis['trainees']['delta_week'])]) }}</div>
        </div>
        <div class="g-panel g-kpi">
            <div class="g-kpi__label">{{ __('Confirmed operations today') }}</div>
            <div class="g-kpi__value">{{ number_format($kpis['confirmed_ops_today']['value']) }}</div>
            <div class="g-kpi__delta">{{ __(':n vs yesterday', ['n' => $pct($kpis['confirmed_ops_today']['delta_pct'])]) }}</div>
        </div>
        <div class="g-panel g-kpi">
            <div class="g-kpi__label">{{ __('Commission today') }}</div>
            <div class="g-kpi__value">{{ egp($kpis['commission_today']['amount']) }}</div>
            <div class="g-kpi__delta">{{ __(':n vs yesterday', ['n' => $pct($kpis['commission_today']['delta_pct'])]) }}</div>
        </div>
    </section>

    <section class="g-grid g-grid--4" aria-label="{{ __('Waiting for you') }}">
        @foreach ($queueLinks as $q)
            @if ($me->can($q['can']))
                <a class="g-queue" href="{{ route($q['route'], $q['params']) }}">
                    <span class="g-queue__count">{{ $q['count'] }}</span>
                    <span>{{ $q['label'] }}</span>
                    @include('dashboard.partials.icon', ['name' => 'chevron', 'flip' => true])
                </a>
            @endif
        @endforeach
    </section>

    <div class="g-split">
        <section class="g-panel g-panel--flush">
            <div class="g-panel__head">
                <h2 class="g-h2">{{ __('Latest platform revenue') }}</h2>
                @can('wallets-index')
                    <a href="{{ route('Admin.finance.revenue') }}">{{ __('Full log') }}</a>
                @endcan
            </div>
            <div class="g-table-wrap">
                <table class="g-table">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('Time') }}</th>
                            <th scope="col">{{ __('Gym') }}</th>
                            <th scope="col">{{ __('Description') }}</th>
                            <th scope="col">{{ __('Type') }}</th>
                            <th scope="col">{{ __('Amount') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($latestOperations as $op)
                            <tr>
                                <td class="g-muted g-ltr">{{ admin_time($op->created_at) }}</td>
                                <td>{{ $op->gym?->name_ar ?? '—' }}</td>
                                <td class="g-muted" style="white-space:normal">{{ \Illuminate\Support\Str::limit($op->description, 50) }}</td>
                                <td><span class="g-chip">{{ op_type_label($op->type) }}</span></td>
                                <td class="is-commission">{{ egp($op->amount) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5"><div class="g-empty"><strong>{{ __('No confirmed operations yet') }}</strong>{{ __('They appear here as soon as reception and the trainee confirm a payment.') }}</div></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <div class="g-stack">
            <section class="g-panel">
                <div class="g-panel__head">
                    <h2 class="g-h2">{{ __('Commission · last 7 days') }}</h2>
                </div>
                <div class="g-panel__body">
                    <div class="g-bars" role="img" aria-label="{{ __('Commission per day for the last 7 days') }}">
                        @foreach ($commissionWeek as $d)
                            <div class="g-bars__col {{ $loop->last ? 'is-current' : '' }}">
                                <span class="g-bars__val">{{ $d['amount'] >= 1000 ? number_format($d['amount'] / 1000, 1).'k' : number_format($d['amount']) }}</span>
                                <span class="g-bars__bar" style="height: {{ max(4, round($d['amount'] / $maxDay * 110)) }}px"></span>
                                <span class="g-bars__day">{{ $d['day'] }}</span>
                            </div>
                        @endforeach
                    </div>
                </div>
            </section>

            <section class="g-panel">
                <div class="g-panel__head">
                    <h2 class="g-h2">{{ __('Gyms with low balance') }}</h2>
                    @can('wallets-index')
                        <a href="{{ route('Admin.finance.wallets', ['low' => 1]) }}">{{ __('All balances') }}</a>
                    @endcan
                </div>
                <div class="g-panel__body">
                    @if ($lowBalanceGyms->count())
                        <ul class="g-dot-list">
                            @foreach ($lowBalanceGyms as $w)
                                <li><span>{{ $w->user?->name }}</span><span class="is-low">{{ egp($w->balance) }}</span></li>
                            @endforeach
                        </ul>
                    @else
                        <p class="g-muted" style="margin:0">{{ __('Every gym is above the alert threshold.') }}</p>
                    @endif
                </div>
            </section>

            <section class="g-grid g-grid--2">
                <div class="g-panel g-kpi">
                    <div class="g-kpi__label">{{ __('Gym owners') }}</div>
                    <div class="g-kpi__value">{{ number_format($gymOwners) }}</div>
                </div>
                <div class="g-panel g-kpi">
                    <div class="g-kpi__label">{{ __('Platform revenue') }}</div>
                    <div class="g-kpi__value" style="font-size:22px">{{ egp($platformIncome) }}</div>
                </div>
            </section>
        </div>
    </div>
@endsection
