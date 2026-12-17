{{--
    A2 · Gym approvals (GODGY admin template)   route: Admin.gym_requests.index   ?status=&gym=&search=
    Controller passes: $status (string), $counts (status => total), $gyms (paginator), $gym (selected Gym|null)
    Actions are JSON (data-action): Admin.gym_requests.approve / reject / toggle
    Live: the tabs, the queue and the detail (data-live) refresh every 20 s — godgy-admin.js
--}}
@extends('dashboard.layouts.app')

@php use App\Enums\GymStatusEnum; @endphp

@section('title', __('Gym approvals'))
@section('subtitle', __('Review a gym’s details before trainees can see it'))

@section('topbar-actions')
    <nav class="g-tabs" aria-label="{{ __('Filter by status') }}" data-live="gym-tabs"
         data-live-count="{{ $counts[GymStatusEnum::PENDING->value] ?? 0 }}"
         data-live-new="{{ __('A new gym is waiting for review.') }}">
        @foreach ([GymStatusEnum::PENDING, GymStatusEnum::APPROVED, GymStatusEnum::REJECTED, GymStatusEnum::SUSPENDED, GymStatusEnum::DRAFT] as $s)
            <a href="{{ route('Admin.gym_requests.index', ['status' => $s->value]) }}" class="{{ $status === $s->value ? 'is-active' : '' }}"
               @if ($status === $s->value) aria-current="true" @endif>
                {{ $s->label() }} ({{ $counts[$s->value] ?? 0 }})
            </a>
        @endforeach
    </nav>
@endsection

@section('content')
    <div class="g-split g-split--wide-start">
        <div class="g-queue-list" aria-label="{{ __('Gyms') }}" data-live="gym-queue">
            @if (request('search'))
                <div class="g-notice g-notice--info">
                    @include('dashboard.partials.icon', ['name' => 'search'])
                    <span>{{ __('Results for “:q”', ['q' => request('search')]) }} · <a href="{{ route('Admin.gym_requests.index', ['status' => $status]) }}">{{ __('Clear') }}</a></span>
                </div>
            @endif
            @forelse ($gyms as $item)
                <a href="{{ route('Admin.gym_requests.index', array_filter(['status' => $status, 'gym' => $item->id, 'search' => request('search'), 'page' => request('page')])) }}"
                   class="g-queue-item {{ $gym && $gym->id === $item->id ? 'is-active' : '' }}">
                    <span class="g-queue-item__top">
                        <span class="g-queue-item__name">{{ $item->name_ar }}</span>
                        <span class="g-queue-item__when">{{ $item->created_at->diffForHumans() }}</span>
                    </span>
                    <span class="g-queue-item__meta">{{ collect([$item->region?->name_ar, $item->city?->name_ar])->filter()->join(' · ') }} · {{ $item->owner?->name }}</span>
                </a>
            @empty
                <div class="g-panel g-empty">
                    <strong>{{ __('Nothing waiting') }}</strong>
                    {{ __('New gyms appear here when owners submit them.') }}
                </div>
            @endforelse
            @if ($gyms->hasPages())
                <div style="direction:ltr">{!! $gyms->withQueryString()->links('pagination::simple-bootstrap-5') !!}</div>
            @endif
        </div>

        @if ($gym)
            <section class="g-panel g-detail" id="gym-{{ $gym->id }}" aria-labelledby="gym-name" data-live="gym-detail" data-live-param="gym={{ $gym->id }}">
                <div class="g-detail__head">
                    @foreach (collect([$gym->cover, $gym->logo])->filter()->merge($gym->images->pluck('path'))->take(2) as $photo)
                        <img class="g-photo" src="{{ asset('storage/' . $photo) }}" alt="">
                    @endforeach
                    <div class="g-detail__facts">
                        <h2 class="g-detail__name" id="gym-name">{{ $gym->name_ar }} <span class="g-muted" style="font-size:14px;font-weight:500">{{ $gym->name_en }}</span></h2>
                        <div>{{ collect([$gym->region?->name_ar, $gym->city?->name_ar])->filter()->join(' · ') }}@if ($gym->address) — {{ $gym->address }}@endif</div>
                        <div class="g-muted">{{ __('Owner') }}: {{ $gym->owner?->name }} · <span class="g-ltr">{{ $gym->owner?->phone }}</span> · {{ __('Balance') }} {{ egp($gym->owner?->wallet?->balance) }}</div>
                        <div><span class="g-tag {{ status_tag($gym->status) }}">{{ $gym->status->label() }}</span>
                            @if ($gym->rejection_reason) <span class="g-muted">— {{ $gym->rejection_reason }}</span> @endif
                        </div>
                    </div>
                </div>

                @php $equipment = collect($gym->equipment ?? [])->map(fn ($e) => __("enums.$e"))->merge($gym->equipmentItems->map(fn ($e) => $e->name . ' × ' . $e->quantity)); @endphp
                @if ($equipment->isNotEmpty())
                    <div>
                        <div class="g-muted" style="margin-bottom:8px">{{ __('Equipment') }}</div>
                        <div class="g-chips">
                            @foreach ($equipment as $eq)
                                <span class="g-chip">{{ $eq }}</span>
                            @endforeach
                        </div>
                    </div>
                @endif

                <div class="g-panel g-panel--flush">
                    <div class="g-table-wrap">
                        <table class="g-table">
                            <thead>
                                <tr>
                                    <th scope="col">{{ __('Service') }}</th>
                                    <th scope="col">{{ __('Peak') }}</th>
                                    <th scope="col">{{ __('Mid') }}</th>
                                    <th scope="col">{{ __('Off-peak') }}</th>
                                    <th scope="col">{{ __('Capacity') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($gym->services->reject(fn ($s) => $s->isSubscription())->concat($gym->plans) as $s)
                                    <tr>
                                        <td class="is-strong">{{ $s instanceof \App\Models\GymService ? $s->displayName() : $s->type->label() }}</td>
                                        @foreach (['peak', 'mid', 'off_peak'] as $tier)
                                            @php $t = $s->tier($tier); @endphp
                                            <td>{{ $t ? egp($t->price) : '—' }}</td>
                                        @endforeach
                                        <td class="g-muted">{{ $s->capacity ?? $gym->daily_capacity ?? '—' }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="g-muted">{{ __('No services added yet.') }}</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="g-detail__actions">
                    @can('gym_requests-show')
                        <a class="g-btn g-btn--ghost" href="{{ route('Admin.gym_requests.show', $gym) }}">{{ __('Full details') }}</a>
                    @endcan
                    @can('gym_requests-update')
                        @if ($gym->status === GymStatusEnum::PENDING)
                            <button type="button" class="g-btn g-btn--danger"
                                    data-action="{{ route('Admin.gym_requests.reject', $gym) }}"
                                    data-reason="{{ __('Note to the owner (they will see it)') }}"
                                    data-reason-field="reason"
                                    data-confirm="{{ __('The owner will be told why and can resubmit.') }}"
                                    data-done="{{ __('Gym rejected. The owner has been notified.') }}"
                                    data-failed="{{ __('Couldn’t reject the gym. Try again.') }}"
                                    data-reload>
                                {{ __('Reject') }}
                            </button>
                        @endif
                        @if (! in_array($gym->status, [GymStatusEnum::APPROVED, GymStatusEnum::SUSPENDED], true))
                            <button type="button" class="g-btn g-btn--primary"
                                    data-action="{{ route('Admin.gym_requests.approve', $gym) }}"
                                    data-confirm="{{ __(':name will become visible to trainees right away.', ['name' => $gym->name_ar]) }}"
                                    data-done="{{ __('Gym approved and published.') }}"
                                    data-failed="{{ __('Couldn’t approve the gym. Try again.') }}"
                                    data-reload>
                                {{ __('Approve & publish gym') }}
                            </button>
                        @else
                            @php $suspended = $gym->status === GymStatusEnum::SUSPENDED; @endphp
                            <button type="button" class="g-btn {{ $suspended ? 'g-btn--primary' : 'g-btn--danger' }}"
                                    data-action="{{ route('Admin.gym_requests.toggle', $gym) }}"
                                    data-confirm="{{ $suspended ? __(':name will become visible to trainees right away.', ['name' => $gym->name_ar]) : __(':name will be hidden from trainees until you re-activate it.', ['name' => $gym->name_ar]) }}"
                                    data-failed="{{ __('Couldn’t change the gym. Try again.') }}"
                                    data-reload>
                                {{ $suspended ? __('Re-activate') : __('Suspend') }}
                            </button>
                        @endif
                    @endcan
                </div>
            </section>
        @else
            <div class="g-panel g-empty" data-live="gym-detail">
                <strong>{{ __('Pick a gym to review') }}</strong>
                {{ __('Its details, prices and photos will show here.') }}
            </div>
        @endif
    </div>
@endsection
