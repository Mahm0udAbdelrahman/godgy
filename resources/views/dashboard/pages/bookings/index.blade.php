{{--
    Bookings across all gyms   route: Admin.bookings.index   ?status=&gym_id=&q=&from=&to=
    Controller passes: $bookings (paginator), $counts (per status, honouring the other filters), $status, $summary, $gyms, $filters
--}}
@extends('dashboard.layouts.app')

@php
    use App\Enums\BookingStatusEnum;
    $keep = array_filter(\Illuminate\Support\Arr::except($filters, 'status'));   // filters kept when switching tabs
@endphp

@section('title', __('Bookings'))
@section('subtitle', __('Who booked at each gym, which service and how the visit went'))

@section('content')
    <section class="g-grid g-grid--4" aria-label="{{ __('Summary') }}">
        @foreach ([
            __('Bookings')                   => number_format($summary['total']),
            __('Bookings today')             => number_format($summary['today']),
            __('Trainees who booked')        => number_format($summary['trainees']),
            __('Value of attended bookings') => egp($summary['attended']),
        ] as $label => $value)
            <div class="g-panel g-kpi">
                <div class="g-kpi__label">{{ $label }}</div>
                <div class="g-kpi__value">{{ $value }}</div>
            </div>
        @endforeach
    </section>

    <section class="g-panel" aria-label="{{ __('Filters') }}">
        <form method="GET" action="{{ route('Admin.bookings.index') }}" class="g-panel__body g-filters">
            @if ($status)<input type="hidden" name="status" value="{{ $status }}">@endif
            <label class="g-field">
                {{ __('Gym') }}
                <select class="g-input" name="gym_id">
                    <option value="">{{ __('All gyms') }}</option>
                    @foreach ($gyms as $g)
                        <option value="{{ $g->id }}" @selected((string) ($filters['gym_id'] ?? '') === (string) $g->id)>{{ $g->name_ar ?: $g->name_en }}</option>
                    @endforeach
                </select>
            </label>
            <label class="g-field">
                {{ __('Search') }}
                <input class="g-input" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="{{ __('Trainee name, phone or booking code') }}">
            </label>
            <label class="g-field">
                {{ __('From') }}
                <input class="g-input g-ltr" type="date" name="from" value="{{ $filters['from'] ?? '' }}">
            </label>
            <label class="g-field">
                {{ __('To') }}
                <input class="g-input g-ltr" type="date" name="to" value="{{ $filters['to'] ?? '' }}">
            </label>
            <div class="g-filters__actions">
                <button type="submit" class="g-btn g-btn--primary">{{ __('Filter') }}</button>
                @if (array_filter($filters))
                    <a class="g-btn g-btn--ghost" href="{{ route('Admin.bookings.index') }}">{{ __('Clear') }}</a>
                @endif
            </div>
        </form>
    </section>

    <section class="g-panel g-panel--flush" aria-labelledby="bookings-title">
        <div class="g-panel__head g-panel__head--wrap">
            <h2 class="g-h2" id="bookings-title">{{ __('Bookings') }}</h2>
            <nav class="g-tabs g-tabs--wrap" aria-label="{{ __('Filter by status') }}">
                <a href="{{ route('Admin.bookings.index', $keep) }}" class="{{ $status ? '' : 'is-active' }}"
                   @unless ($status) aria-current="true" @endunless>{{ __('All') }} ({{ $summary['total'] }})</a>
                @foreach (BookingStatusEnum::cases() as $s)
                    <a href="{{ route('Admin.bookings.index', $keep + ['status' => $s->value]) }}" class="{{ $status === $s->value ? 'is-active' : '' }}"
                       @if ($status === $s->value) aria-current="true" @endif>{{ $s->adminLabel() }} ({{ $counts[$s->value] ?? 0 }})</a>
                @endforeach
            </nav>
        </div>
        <div class="g-table-wrap">
            <table class="g-table">
                <thead>
                    <tr>
                        <th scope="col">{{ __('Code') }}</th>
                        <th scope="col">{{ __('Trainee') }}</th>
                        <th scope="col">{{ __('Gym') }}</th>
                        <th scope="col">{{ __('Service') }}</th>
                        <th scope="col">{{ __('Date') }}</th>
                        <th scope="col">{{ __('Window') }}</th>
                        <th scope="col">{{ __('Price') }}</th>
                        <th scope="col">{{ __('Status') }}</th>
                        <th scope="col"><span class="g-sr-only">{{ __('Actions') }}</span></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($bookings as $b)
                        <tr>
                            <td class="g-ltr g-muted">{{ $b->code }}</td>
                            <td>
                                <span class="is-strong">{{ $b->trainee?->name ?? '—' }}</span>
                                <div class="g-cell-note g-ltr">{{ $b->trainee?->phone ?: $b->trainee?->email }}</div>
                            </td>
                            <td>
                                {{ $b->gym?->name_ar ?: $b->gym?->name_en }}
                                @if ($b->branch)<div class="g-cell-note">{{ $b->branch->name }}</div>@endif
                            </td>
                            <td>{{ $b->itemName() }}</td>
                            <td class="g-ltr">{{ $b->booking_date?->format('Y-m-d') }}</td>
                            <td>
                                {{ $b->tier?->label() }}
                                <div class="g-cell-note g-ltr">{{ $b->windowLabel() }}</div>
                            </td>
                            <td class="is-money">{{ egp($b->price) }}</td>
                            <td><span class="g-tag {{ status_tag($b->status) }}">{{ $b->status->adminLabel() }}</span></td>
                            <td>
                                @can('bookings-show')
                                    <a class="g-btn g-btn--ghost g-btn--sm" href="{{ route('Admin.bookings.show', $b) }}">{{ __('Details') }}</a>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="9"><div class="g-empty"><strong>{{ __('No bookings here') }}</strong>{{ __('Bookings appear here as soon as a trainee books at a gym.') }}</div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($bookings->hasPages())
            <div class="g-pager-row">{!! $bookings->links('pagination::bootstrap-5') !!}</div>
        @endif
    </section>
@endsection
