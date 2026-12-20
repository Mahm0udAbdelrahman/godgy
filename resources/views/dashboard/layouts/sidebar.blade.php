{{--
    Sidebar (GODGY admin template). Items are hidden when the admin lacks the
    Spatie permission — the routes are protected by the permission middleware too.
--}}
@php
    $counts = $adminCounts ?? [];
    $sections = [
        null => [
            ['route' => 'Admin.home',                  'active' => 'Admin.home',              'label' => __('Overview'),               'icon' => 'home',         'can' => null,                       'badge' => null],
        ],
        __('Platform') => [
            ['route' => 'Admin.gym_requests.index',    'active' => 'Admin.gym_requests.*',    'label' => __('Gym approvals'),          'icon' => 'check-square', 'can' => 'gym_requests-index',       'badge' => $counts['gyms_pending'] ?? 0],
            ['route' => 'Admin.bookings.index',        'active' => 'Admin.bookings.*',        'label' => __('Bookings'),               'icon' => 'calendar',     'can' => 'bookings-index',           'badge' => null],
            ['route' => 'Admin.plans.subscriptions',   'active' => 'Admin.plans.*',           'label' => __('Plans'),                  'icon' => 'layers',       'can' => 'bookings-index',           'badge' => null],
            ['route' => 'Admin.topups.index',          'active' => 'Admin.topups.*',          'label' => __('Finance & top-ups'),      'icon' => 'card',         'can' => 'topups-index',             'badge' => $counts['topups_pending'] ?? 0],
            ['route' => 'Admin.finance.wallets',       'active' => 'Admin.finance.*',         'label' => __('Balances & Revenue'),     'icon' => 'wallet',       'can' => 'wallets-index',            'badge' => null],
            ['route' => 'Admin.settings.commissions',  'active' => 'Admin.settings.commissions', 'label' => __('Commissions & fees'),  'icon' => 'sliders',      'can' => 'settings-index',           'badge' => null],
            ['route' => 'Admin.switches.index',        'active' => 'Admin.switches.*',        'label' => __('Switches'),               'icon' => 'toggle',       'can' => 'settings-index',           'badge' => null],
            ['route' => 'Admin.services.index',        'active' => 'Admin.services.*',        'label' => __('Services & Commissions'), 'icon' => 'layers',      'can' => 'services-index',           'badge' => null],
            ['route' => 'Admin.topup_packages.index',  'active' => 'Admin.topup_packages.*',  'label' => __('Top-up Packages'),        'icon' => 'package',      'can' => 'topup_packages-index',     'badge' => null],
            ['route' => 'Admin.locations.index',       'active' => 'Admin.locations.*',       'label' => __('Locations'),              'icon' => 'map',          'can' => 'locations-index',          'badge' => null],
            ['route' => 'Admin.marketing_ads.index',   'active' => 'Admin.marketing_ads.*',   'label' => __('Marketing & Reports'),    'icon' => 'megaphone',    'can' => 'marketing_ads-index',      'badge' => $counts['ads_pending'] ?? 0],
            ['route' => 'Admin.tickets.index',         'active' => 'Admin.tickets.*',         'label' => __('Support'),                'icon' => 'chat',         'can' => 'tickets-index',            'badge' => $counts['tickets_open'] ?? 0],
            ['route' => 'Admin.send_notifications.index', 'active' => 'Admin.send_notifications.*', 'label' => __('Send Notification'), 'icon' => 'send',      'can' => 'send_notifications-index', 'badge' => null],
            ['route' => 'Admin.settings.index',        'active' => 'Admin.settings.index',        'label' => __('Settings'),               'icon' => 'settings',     'can' => 'settings-index',           'badge' => null],
            ['route' => 'Admin.audit_logs.index',      'active' => 'Admin.audit_logs.*',      'label' => __('Audit Log'),              'icon' => 'clipboard',    'can' => 'audit_logs-index',         'badge' => null],
        ],
        __('Accounts') => [
            ['route' => 'Admin.trainees.index',        'active' => 'Admin.trainees.*',        'label' => __('Trainees'),               'icon' => 'users',        'can' => 'trainees-index',           'badge' => null],
            ['route' => 'Admin.gyms.index',            'active' => 'Admin.gyms.*',            'label' => __('Gym owners'),             'icon' => 'gym',          'can' => 'gyms-index',               'badge' => null],
            ['route' => 'Admin.users.index',           'active' => 'Admin.users.*',           'label' => __('Admins'),                 'icon' => 'user',         'can' => 'users-index',              'badge' => null],
            ['route' => 'Admin.roles.index',           'active' => 'Admin.roles.*',           'label' => __('Roles'),                  'icon' => 'shield',       'can' => 'roles-index',              'badge' => null],
        ],
    ];
    $me = auth()->user();
    $otherLocale = app()->getLocale() === 'ar' ? 'en' : 'ar';
@endphp
<aside class="g-sidebar" id="admin-nav" aria-label="{{ __('Main menu') }}">
    <a class="g-brand" href="{{ route('Admin.home') }}">
        <img src="{{ asset('admin/img/godgy-icon.svg') }}" alt="">
        <span>
            <span class="g-brand__name">GODGY</span>
            <span class="g-brand__sub" style="display:block">{{ __('Admin console') }}</span>
        </span>
    </a>

    @foreach ($sections as $caption => $items)
        @php $visible = array_filter($items, fn ($i) => is_null($i['can']) || $me->can($i['can'])); @endphp
        @if (count($visible))
            @if ($caption)
                <div class="g-nav__caption">{{ $caption }}</div>
            @endif
            <ul class="g-nav">
                @foreach ($visible as $item)
                    <li>
                        <a href="{{ route($item['route']) }}"
                           class="g-nav__item {{ request()->routeIs($item['active']) ? 'is-active' : '' }}"
                           @if (request()->routeIs($item['active'])) aria-current="page" @endif>
                            @include('dashboard.partials.icon', ['name' => $item['icon']])
                            <span>{{ $item['label'] }}</span>
                            @if (!empty($item['badge']))
                                <span class="g-badge" aria-label="{{ __(':count waiting', ['count' => $item['badge']]) }}">{{ $item['badge'] }}</span>
                            @endif
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    @endforeach

    <div class="g-sidebar__foot">
        <a href="{{ route('Admin.profile') }}" class="g-nav__item {{ request()->routeIs('Admin.profile') ? 'is-active' : '' }}">
            @include('dashboard.partials.icon', ['name' => 'user'])
            <span>{{ __('My profile') }}</span>
        </a>
        <a href="{{ LaravelLocalization::getLocalizedURL($otherLocale, null, [], true) }}" class="g-nav__item" hreflang="{{ $otherLocale }}">
            @include('dashboard.partials.icon', ['name' => 'language'])
            <span>{{ $otherLocale === 'ar' ? 'العربية' : 'English' }}</span>
        </a>
        <form method="POST" action="{{ route('Admin.logout') }}">
            @csrf
            <button type="submit" class="g-nav__item" style="width:100%;border:0;background:none;cursor:pointer;text-align:start">
                @include('dashboard.partials.icon', ['name' => 'logout', 'flip' => true])
                <span>{{ __('Sign out') }}</span>
            </button>
        </form>
    </div>
</aside>
