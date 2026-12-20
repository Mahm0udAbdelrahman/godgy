{{--
    Plans · Freezes (read-only)   route: Admin.plans.freezes   ?status=&fee_status=&gym_id=
    Controller passes: $freezes (paginator), $filters, $gyms, $statuses, $pendingUnfreeze (freeze ids), $owed
--}}
@extends('dashboard.layouts.app')

@section('title', __('Plans'))
@section('subtitle', __('Every freeze, with its fee owed or paid'))

@section('content')
    <section class="g-grid g-grid--4" aria-label="{{ __('Summary') }}">
        <div class="g-panel g-kpi">
            <div class="g-kpi__label">{{ __('Freeze fees owed now') }}</div>
            <div class="g-kpi__value">{{ egp($owed) }}</div>
        </div>
    </section>

    @include('dashboard.pages.plans._filters', [
        'route' => 'Admin.plans.freezes',
        'extra' => ['name' => 'fee_status', 'label' => __('Fee'), 'options' => ['owed' => __('Owed'), 'paid' => __('Paid')]],
    ])

    <section class="g-panel g-panel--flush" aria-labelledby="freezes-title">
        <div class="g-panel__head g-panel__head--wrap">
            <h2 class="g-h2" id="freezes-title">{{ __('Freezes') }} ({{ $freezes->total() }})</h2>
            @include('dashboard.pages.plans._tabs', ['current' => 'freezes'])
        </div>
        <div class="g-table-wrap">
            <table class="g-table">
                <thead>
                    <tr>
                        <th scope="col">#</th>
                        <th scope="col">{{ __('Trainee') }}</th>
                        <th scope="col">{{ __('Gym') }}</th>
                        <th scope="col">{{ __('Days') }}</th>
                        <th scope="col">{{ __('Frozen') }}</th>
                        <th scope="col">{{ __('Fee') }}</th>
                        <th scope="col">{{ __('Fee status') }}</th>
                        <th scope="col">{{ __('Status') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($freezes as $f)
                        <tr>
                            <td class="g-ltr g-muted">{{ $f->id }}</td>
                            <td>{{ $f->subscription?->trainee?->name ?? '—' }}</td>
                            <td>{{ $f->subscription?->gym?->name_ar ?: $f->subscription?->gym?->name_en }}</td>
                            <td>{{ $f->days }}</td>
                            <td class="g-ltr">{{ $f->starts_at?->format('Y-m-d') }} → {{ $f->ends_at?->format('Y-m-d') }}</td>
                            <td class="is-money">{{ egp($f->fee) }}</td>
                            <td>
                                <span class="g-tag {{ $f->fee_status === 'paid' ? 'g-tag--ok' : 'g-tag--warn' }}">{{ $f->fee_status === 'paid' ? __('Paid') : __('Owed') }}</span>
                                @if (in_array($f->id, $pendingUnfreeze, true))<div class="g-cell-note">{{ __('Unfreeze waiting for the gym') }}</div>@endif
                            </td>
                            <td><span class="g-tag {{ status_tag($f->status->value === 'awaiting_unfreeze' ? 'pending' : $f->status) }}">{{ $f->status->label() }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="8"><div class="g-empty"><strong>{{ __('No freezes here') }}</strong>{{ __('Freezes appear here as soon as a trainee freezes a plan.') }}</div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($freezes->hasPages())
            <div class="g-pager-row">{!! $freezes->links('pagination::bootstrap-5') !!}</div>
        @endif
    </section>
@endsection
