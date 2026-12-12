{{--
    A5 · Switches (GODGY admin template)   route: Admin.switches.index
    Controller passes: $services (Service models), $features [key, name, note, enabled], $governorates [id, name, country, gyms, enabled]
    Each switch sends PATCH { "enabled": true|false } and expects JSON { "message": "..." }.
--}}
@extends('dashboard.layouts.app')

@section('title', __('Switches'))
@section('subtitle', __('Control which services appear and where the platform is live'))

@section('content')
    @php
        $me = auth()->user();
        $canServices = $me->can('services-update');
        $canFeatures = $me->can('settings-update');
        $canGov = $me->can('locations-update');
    @endphp

    <div class="g-notice g-notice--info">
        @include('dashboard.partials.icon', ['name' => 'info'])
        <span>{{ __('A service only appears and works when both the admin switch and the gym owner’s switch are on. Turning something off stops new bookings; existing bookings and plans stay valid.') }}</span>
    </div>

    <div class="g-split g-split--settings">
        <div class="g-stack">
            <section class="g-panel g-panel--flush" aria-labelledby="services-title">
                <div class="g-panel__head"><h2 class="g-h2" id="services-title">{{ __('Service visibility · all gyms') }}</h2></div>
                @foreach ($services as $s)
                    <div class="g-setting">
                        <div class="g-setting__text">
                            <div class="g-setting__name" id="svc-{{ $s->id }}">{{ $s->name_ar }} <span class="g-muted" style="font-weight:500">· {{ $s->name_en }}</span></div>
                            <div class="g-setting__note">{{ $s->kind->label() }}</div>
                        </div>
                        <span class="g-setting__state {{ $s->is_visible ? 'is-on' : '' }}" data-on="{{ __('Visible') }}" data-off="{{ __('Hidden') }}">{{ $s->is_visible ? __('Visible') : __('Hidden') }}</span>
                        <button type="button" class="g-switch" role="switch" @disabled(! $canServices)
                                aria-checked="{{ $s->is_visible ? 'true' : 'false' }}" aria-labelledby="svc-{{ $s->id }}"
                                data-url="{{ route('Admin.switches.services.update', $s) }}"
                                data-confirm-off="{{ __(':name will be hidden at every gym. New bookings stop right away.', ['name' => $s->name_ar]) }}"
                                data-confirm-ok="{{ __('Turn off') }}"
                                data-done-on="{{ __(':name is visible again at all gyms.', ['name' => $s->name_ar]) }}"
                                data-done-off="{{ __(':name is hidden at all gyms.', ['name' => $s->name_ar]) }}"
                                data-failed="{{ __('Couldn’t change :name. Try again.', ['name' => $s->name_ar]) }}"></button>
                    </div>
                @endforeach
            </section>

            <section class="g-panel g-panel--flush" aria-labelledby="features-title">
                <div class="g-panel__head"><h2 class="g-h2" id="features-title">{{ __('Features') }}</h2></div>
                @foreach ($features as $f)
                    <div class="g-setting">
                        <div class="g-setting__text">
                            <div class="g-setting__name" id="feat-{{ $f['key'] }}">{{ $f['name'] }}</div>
                            <div class="g-setting__note">{{ $f['note'] }}</div>
                        </div>
                        <span class="g-setting__state {{ $f['enabled'] ? 'is-on' : '' }}" data-on="{{ __('On') }}" data-off="{{ __('Off') }}">{{ $f['enabled'] ? __('On') : __('Off') }}</span>
                        <button type="button" class="g-switch" role="switch" @disabled(! $canFeatures)
                                aria-checked="{{ $f['enabled'] ? 'true' : 'false' }}" aria-labelledby="feat-{{ $f['key'] }}"
                                data-url="{{ route('Admin.switches.features.update', $f['key']) }}"
                                data-confirm-off="{{ __(':name will be turned off for every gym.', ['name' => $f['name']]) }}"
                                data-confirm-ok="{{ __('Turn off') }}"
                                data-done-on="{{ __(':name is on.', ['name' => $f['name']]) }}"
                                data-done-off="{{ __(':name is off.', ['name' => $f['name']]) }}"
                                data-failed="{{ __('Couldn’t change :name. Try again.', ['name' => $f['name']]) }}"></button>
                    </div>
                @endforeach
            </section>
        </div>

        <section class="g-panel g-panel--flush" aria-labelledby="gov-title">
            <div class="g-panel__head">
                <div>
                    <h2 class="g-h2" id="gov-title">{{ __('Governorates') }}</h2>
                    <div class="g-sub">{{ __('Turn on the governorates where GODGY is live') }}</div>
                </div>
                @can('locations-index')
                    <a href="{{ route('Admin.locations.index') }}">{{ __('Manage') }}</a>
                @endcan
            </div>
            @forelse ($governorates as $g)
                <div class="g-setting">
                    <div class="g-setting__text">
                        <div class="g-setting__name" id="gov-{{ $g['id'] }}">{{ $g['name'] }}</div>
                        @if ($g['country'])<div class="g-setting__note">{{ $g['country'] }}</div>@endif
                    </div>
                    <span class="g-muted" style="font-size:12px">{{ $g['gyms'] ? trans_choice(':count gym|:count gyms', $g['gyms'], ['count' => $g['gyms']]) : '—' }}</span>
                    <button type="button" class="g-switch" role="switch" @disabled(! $canGov)
                            aria-checked="{{ $g['enabled'] ? 'true' : 'false' }}" aria-labelledby="gov-{{ $g['id'] }}"
                            data-url="{{ route('Admin.switches.governorates.update', $g['id']) }}"
                            @if ($g['gyms']) data-confirm-off="{{ __('Gyms in :name will be hidden from trainees.', ['name' => $g['name']]) }}" data-confirm-ok="{{ __('Turn off') }}" @endif
                            data-done-on="{{ __(':name is live.', ['name' => $g['name']]) }}"
                            data-done-off="{{ __(':name is off.', ['name' => $g['name']]) }}"
                            data-failed="{{ __('Couldn’t change :name. Try again.', ['name' => $g['name']]) }}"></button>
                </div>
            @empty
                <div class="g-empty">{{ __('No governorates yet.') }}</div>
            @endforelse
        </section>
    </div>
@endsection
