{{--
    A3 · Finance & top-ups (GODGY admin template)   route: Admin.topups.index   ?status=
    Controller passes: $status, $counts, $summary, $topups (paginator), $revenueByType, $balances, $threshold
    Actions are JSON (data-action): Admin.topups.approve / Admin.topups.reject (reason sent as "note")
--}}
@extends('dashboard.layouts.app')

@php use App\Enums\TopupStatusEnum; @endphp

@section('title', __('Finance & top-ups'))
@section('subtitle', __('Approve package top-ups and track balances and commission'))

@section('topbar-actions')
    @can('wallets-index')
        <a class="g-btn g-btn--ghost" href="{{ route('Admin.finance.revenue') }}">
            @include('dashboard.partials.icon', ['name' => 'clipboard'])
            {{ __('Revenue log') }}
        </a>
    @endcan
@endsection

@section('content')
    <section class="g-grid g-grid--3" aria-label="{{ __('Summary') }}">
        <div class="g-panel g-kpi">
            <div class="g-kpi__label">{{ __('Top-ups awaiting approval') }}</div>
            <div class="g-kpi__value">{{ $summary['pending_count'] }} · {{ egp($summary['pending_amount']) }}</div>
        </div>
        <div class="g-panel g-kpi">
            <div class="g-kpi__label">{{ __('Approved top-ups this month') }}</div>
            <div class="g-kpi__value">{{ egp($summary['approved_month']) }}</div>
        </div>
        <div class="g-panel g-kpi">
            <div class="g-kpi__label">{{ __('Platform revenue this month') }}</div>
            <div class="g-kpi__value">{{ egp($summary['commission_month']) }}</div>
        </div>
    </section>

    <section class="g-panel g-panel--flush" aria-labelledby="topups-title">
        <div class="g-panel__head">
            <div>
                <h2 class="g-h2" id="topups-title">{{ __('Package top-up requests') }}</h2>
                <div class="g-sub">{{ __('Check the transfer arrived before approving. The balance is added immediately.') }}</div>
            </div>
            <nav class="g-tabs" aria-label="{{ __('Filter by status') }}">
                @foreach (TopupStatusEnum::cases() as $s)
                    <a href="{{ route('Admin.topups.index', ['status' => $s->value]) }}" class="{{ $status === $s->value ? 'is-active' : '' }}"
                       @if ($status === $s->value) aria-current="true" @endif>{{ $s->label() }} ({{ $counts[$s->value] ?? 0 }})</a>
                @endforeach
            </nav>
        </div>
        <div class="g-table-wrap">
            <table class="g-table">
                <thead>
                    <tr>
                        <th scope="col">{{ __('Owner') }}</th>
                        <th scope="col">{{ __('Package') }}</th>
                        <th scope="col">{{ __('Method') }}</th>
                        <th scope="col">{{ __('Transfer ref.') }}</th>
                        <th scope="col">{{ __('Paid') }}</th>
                        <th scope="col">{{ __('Credit') }}</th>
                        <th scope="col">{{ __('Receipt') }}</th>
                        <th scope="col">{{ __('Time') }}</th>
                        <th scope="col">@if ($status === TopupStatusEnum::PENDING->value)<span class="g-sr-only">{{ __('Actions') }}</span>@else{{ __('Reviewed by') }}@endif</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($topups as $t)
                        <tr id="topup-{{ $t->id }}">
                            <td><span class="is-strong">{{ $t->user?->name }}</span><div class="g-muted g-ltr" style="font-size:12px">{{ $t->user?->phone }}</div></td>
                            <td>{{ $t->package?->name_ar }}</td>
                            <td>{{ method_label($t->method) }}</td>
                            <td class="g-muted g-ltr">{{ $t->transfer_reference }}<div style="font-size:11px">{{ $t->sender_phone }}</div></td>
                            <td class="is-money">{{ egp($t->amount) }}</td>
                            <td class="is-commission">{{ egp($t->credit) }}</td>
                            <td>@if ($t->receipt)<a href="{{ asset('storage/' . $t->receipt) }}" target="_blank" rel="noopener">{{ __('View') }}</a>@else<span class="g-muted">—</span>@endif</td>
                            <td class="g-muted g-ltr">{{ admin_time($t->created_at) }}</td>
                            <td>
                                @if ($t->status === TopupStatusEnum::PENDING)
                                    @can('topups-update')
                                        <div class="g-actions">
                                            <button type="button" class="g-btn g-btn--primary g-btn--sm"
                                                    data-action="{{ route('Admin.topups.approve', $t) }}"
                                                    data-confirm="{{ __('Add :amount to :gym’s package? Only approve if the transfer :ref has arrived.', ['amount' => egp($t->credit), 'gym' => $t->user?->name, 'ref' => $t->transfer_reference]) }}"
                                                    data-confirm-title="{{ __('Approve top-up') }}"
                                                    data-done="{{ __('Top-up approved. The balance is updated.') }}"
                                                    data-failed="{{ __('Couldn’t approve the top-up. Try again.') }}"
                                                    data-remove="#topup-{{ $t->id }}">
                                                {{ __('Approve') }}
                                            </button>
                                            <button type="button" class="g-btn g-btn--ghost g-btn--sm"
                                                    data-action="{{ route('Admin.topups.reject', $t) }}"
                                                    data-reason="{{ __('Reason (the owner will see it)') }}"
                                                    data-reason-field="note"
                                                    data-confirm-title="{{ __('Reject top-up') }}"
                                                    data-done="{{ __('Top-up rejected. The owner has been notified.') }}"
                                                    data-failed="{{ __('Couldn’t reject the top-up. Try again.') }}"
                                                    data-remove="#topup-{{ $t->id }}">
                                                {{ __('Reject') }}
                                            </button>
                                        </div>
                                    @endcan
                                @else
                                    <span class="g-muted">{{ $t->reviewer?->name }}</span>
                                    @if ($t->admin_note)<div class="g-muted" style="font-size:11px;white-space:normal">{{ $t->admin_note }}</div>@endif
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="9"><div class="g-empty"><strong>{{ __('No top-ups here') }}</strong>{{ __('New requests appear here as soon as an owner sends one.') }}</div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($topups->hasPages())
            <div style="direction:ltr;padding:12px 18px;border-top:1px solid var(--line)">{!! $topups->withQueryString()->links('pagination::bootstrap-5') !!}</div>
        @endif
    </section>

    <div class="g-grid g-grid--2">
        <section class="g-panel" aria-labelledby="by-type-title">
            <div class="g-panel__head"><h2 class="g-h2" id="by-type-title">{{ __('Platform revenue by type · this month') }}</h2></div>
            <div class="g-panel__body g-stack" style="gap:12px">
                @foreach ($revenueByType as $row)
                    <div class="g-hbar">
                        <span class="g-hbar__name">{{ $row['name'] }}</span>
                        <span class="g-hbar__track" aria-hidden="true"><span class="g-hbar__fill" style="width: {{ $row['share'] }}%"></span></span>
                        <span class="g-hbar__val">{{ egp($row['amount']) }}</span>
                    </div>
                @endforeach
            </div>
        </section>

        <section class="g-panel g-panel--flush" id="balances" aria-labelledby="balances-title">
            <div class="g-panel__head">
                <h2 class="g-h2" id="balances-title">{{ __('Gym owner balances') }}</h2>
                @can('wallets-index')
                    <a href="{{ route('Admin.finance.wallets') }}">{{ __('All balances') }}</a>
                @endcan
            </div>
            <div class="g-table-wrap">
                <table class="g-table">
                    <tbody>
                        @forelse ($balances as $w)
                            @php $low = (float) $w->balance <= $threshold; @endphp
                            <tr>
                                <td><span class="is-strong">{{ $w->user?->name }}</span> <span class="g-muted g-ltr">· {{ $w->user?->phone }}</span></td>
                                <td><span class="g-tag {{ $low ? 'g-tag--warn' : 'g-tag--ok' }}">{{ $low ? __('Low') : __('OK') }}</span></td>
                                <td class="is-money" style="text-align:end">
                                    @can('wallets-index')<a href="{{ route('Admin.finance.transactions', $w) }}" style="color:inherit">{{ egp($w->balance) }}</a>@else{{ egp($w->balance) }}@endcan
                                </td>
                            </tr>
                        @empty
                            <tr><td><div class="g-empty">{{ __('No gym owners yet.') }}</div></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
@endsection
