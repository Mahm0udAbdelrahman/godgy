{{--
    Plans · Subscriptions (read-only)   route: Admin.plans.subscriptions   ?status=&gym_id=&q=
    Controller passes: $plans (paginator), $filters, $gyms, $statuses
--}}
@extends('dashboard.layouts.app')

@php
    use App\Http\Resources\V1\SubscriptionResource;
    // what the trainee sees (frozen, waiting for the unfreeze, on the market, …)
    $shown = [
        'pending_activation' => __('Waiting for reception'), 'active' => __('Active'), 'frozen' => __('Frozen'),
        'awaiting_unfreeze' => __('Waiting for unfreeze'), 'listed_for_sale' => __('On the market'), 'expired' => __('Expired'),
    ];
@endphp

@section('title', __('Plans'))
@section('subtitle', __('Every subscription: gym, status, window and check-in days'))

@section('content')
    @include('dashboard.pages.plans._filters', ['route' => 'Admin.plans.subscriptions', 'search' => __('Trainee name, phone or email')])

    <section class="g-panel g-panel--flush" aria-labelledby="plans-title">
        <div class="g-panel__head g-panel__head--wrap">
            <h2 class="g-h2" id="plans-title">{{ __('Subscriptions') }} ({{ $plans->total() }})</h2>
            @include('dashboard.pages.plans._tabs', ['current' => 'subscriptions'])
        </div>
        <div class="g-table-wrap">
            <table class="g-table">
                <thead>
                    <tr>
                        <th scope="col">#</th>
                        <th scope="col">{{ __('Trainee') }}</th>
                        <th scope="col">{{ __('Gym') }}</th>
                        <th scope="col">{{ __('Plan') }}</th>
                        <th scope="col">{{ __('Window') }}</th>
                        <th scope="col">{{ __('Price') }}</th>
                        <th scope="col">{{ __('Dates') }}</th>
                        <th scope="col">{{ __('Check-in days') }}</th>
                        <th scope="col">{{ __('Status') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($plans as $p)
                        @php
                            $state = in_array($p->status->value, ['cancelled', 'sold'], true) ? $p->status->value : SubscriptionResource::statusOf($p);
                        @endphp
                        <tr>
                            <td class="g-ltr g-muted">{{ $p->id }}</td>
                            <td>
                                <span class="is-strong">{{ $p->trainee?->name ?? '—' }}</span>
                                <div class="g-cell-note g-ltr">{{ $p->trainee?->phone ?: $p->trainee?->email }}</div>
                            </td>
                            <td>{{ $p->gym?->name_ar ?: $p->gym?->name_en }}</td>
                            <td>{{ $p->type?->label() }}@if ($p->parent_id)<div class="g-cell-note">{{ __('Renewal or resale') }}</div>@endif</td>
                            <td>
                                {{ $p->tier?->label() }}
                                <div class="g-cell-note g-ltr">{{ substr((string) $p->window_starts_at, 0, 5) }}–{{ substr((string) $p->window_ends_at, 0, 5) }}</div>
                            </td>
                            <td class="is-money">{{ egp($p->price) }}</td>
                            <td class="g-ltr">{{ $p->starts_at?->format('Y-m-d') ?? '—' }} → {{ $p->ends_at?->format('Y-m-d') ?? '—' }}</td>
                            <td>{{ number_format($p->check_ins_count) }}</td>
                            <td><span class="g-tag {{ status_tag($state === 'frozen' || $state === 'awaiting_unfreeze' ? 'pending' : $state) }}">{{ $shown[$state] ?? $p->status->label() }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="9"><div class="g-empty"><strong>{{ __('No subscriptions here') }}</strong>{{ __('Plans appear here as soon as a trainee buys one.') }}</div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($plans->hasPages())
            <div class="g-pager-row">{!! $plans->links('pagination::bootstrap-5') !!}</div>
        @endif
    </section>
@endsection
