@php
    $me = auth()->user();
    $unread = $me->unreadNotifications()->count();
@endphp
<header class="g-topbar">
    <button type="button" class="g-icon-btn g-menu-btn" data-nav-toggle aria-controls="admin-nav" aria-expanded="false" aria-label="{{ __('Open menu') }}">
        @include('dashboard.partials.icon', ['name' => 'menu'])
    </button>

    <div class="g-topbar__title">
        <h1 class="g-h1">@yield('title')</h1>
        @hasSection('subtitle')
            <div class="g-sub">@yield('subtitle')</div>
        @endif
    </div>

    @yield('topbar-actions')

    @can('gym_requests-index')
        <form class="g-search" role="search" method="GET" action="{{ route('Admin.gym_requests.index') }}">
            @include('dashboard.partials.icon', ['name' => 'search'])
            <label class="g-sr-only" for="admin-search">{{ __('Search') }}</label>
            <input id="admin-search" type="search" name="search" value="{{ request('search') }}" placeholder="{{ __('Search gyms') }}">
        </form>
    @endcan

    <button type="button" class="g-icon-btn" data-theme-toggle
            data-label-light="{{ __('Theme: light. Switch to dark') }}"
            data-label-dark="{{ __('Theme: dark. Switch to system') }}"
            data-label-system="{{ __('Theme: system. Switch to light') }}"
            aria-label="{{ __('Change theme') }}">
        @include('dashboard.partials.icon', ['name' => 'theme'])
    </button>

    {{-- Notifications (kept from the previous dashboard) --}}
    <details class="g-pop">
        <summary class="g-icon-btn" aria-label="{{ __('Notifications') }}">
            @include('dashboard.partials.icon', ['name' => 'bell'])
            @if ($unread)
                <span class="g-pop__dot">{{ $unread }}</span>
            @endif
        </summary>
        <div class="g-pop__menu">
            <div class="g-panel__head"><strong class="g-h2">{{ __('Notifications') }}</strong></div>
            <ul class="g-audit">
                @forelse ($me->notifications()->latest()->take(5)->get() as $notification)
                    <li class="{{ $notification->read_at ? 'is-read' : '' }}">
                        <a href="{{ $notification->data['url'] ?? '#' }}?notification_id={{ $notification->id }}" class="mark-as-read" data-id="{{ $notification->id }}">
                            <div class="g-audit__what">{{ $notification->data['message'] ?? __('No message') }}</div>
                            <div class="g-audit__who">{{ $notification->created_at->diffForHumans() }}</div>
                        </a>
                    </li>
                @empty
                    <li><div class="g-audit__what g-muted">{{ __('No new notifications') }}</div></li>
                @endforelse
            </ul>
            <div class="g-pop__foot">
                <a href="{{ route('Admin.notifications.markAllRead') }}" class="g-btn g-btn--ghost g-btn--sm">{{ __('Read All') }}</a>
            </div>
        </div>
    </details>

    <a class="g-avatar" href="{{ route('Admin.profile') }}" title="{{ $me->name }}">{{ mb_substr($me->name ?? 'A', 0, 1) }}</a>
</header>
