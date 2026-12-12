{{-- Usage: @include('dashboard.partials.icon', ['name' => 'home']) — 24px stroke icons, inherit text colour --}}
@php
    $paths = [
        'home'     => 'M3 11 12 4l9 7M5 10v10h5v-6h4v6h5V10',
        'gym'      => 'M6.5 6.5v11M17.5 6.5v11M3.5 9v6M20.5 9v6M6.5 12h11',
        'users'    => 'M9 11.5a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7zM2.5 20a6.5 6.5 0 0 1 13 0M16 4.5a3.5 3.5 0 0 1 0 7M18 14.5a6.5 6.5 0 0 1 3.5 5.5',
        'user'     => 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4 21a8 8 0 0 1 16 0',
        'briefcase'=> 'M3 8h18v12H3zM8 8V5h8v3M3 13h18',
        'wallet'   => 'M3 7h18v12H3zM16 13h2M3 7l3-3h12l3 3',
        'card'     => 'M3 6h18v12H3zM3 10h18M7 15h4',
        'package'  => 'M12 3 3 7.5v9L12 21l9-4.5v-9zM3 7.5l9 4.5 9-4.5M12 12v9',
        'sliders'  => 'M4 6h16M4 12h16M4 18h16M8 4v4M16 10v4M11 16v4',
        'layers'   => 'M12 3 2 8l10 5 10-5zM2 13l10 5 10-5M2 17.5l10 5 10-5',
        'toggle'   => 'M7 7h10a5 5 0 0 1 0 10H7A5 5 0 0 1 7 7zM16 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6z',
        'map'      => 'M12 21s-7-6.2-7-11.5a7 7 0 0 1 14 0C19 14.8 12 21 12 21zM12 12a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5z',
        'megaphone'=> 'M3 11v2a2 2 0 0 0 2 2h2l5 4V5L7 9H5a2 2 0 0 0-2 2zM16 8a5 5 0 0 1 0 8',
        'chat'     => 'M4 5h16v11H8l-4 4zM8 10h8M8 13h5',
        'send'     => 'M21 3 10 14M21 3l-7 18-4-7-7-4z',
        'bell'     => 'M6 16V11a6 6 0 0 1 12 0v5l2 2H4zM10 20a2 2 0 0 0 4 0',
        'settings' => 'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM19 12a7 7 0 0 0-.1-1.2l2-1.6-2-3.4-2.4 1a7 7 0 0 0-2-1.2L14 3h-4l-.5 2.6a7 7 0 0 0-2 1.2l-2.4-1-2 3.4 2 1.6a7 7 0 0 0 0 2.4l-2 1.6 2 3.4 2.4-1a7 7 0 0 0 2 1.2L10 21h4l.5-2.6a7 7 0 0 0 2-1.2l2.4 1 2-3.4-2-1.6c.1-.4.1-.8.1-1.2z',
        'check-square' => 'M4 4h16v16H4zM8 12l3 3 5-6',
        'calendar' => 'M4 6h16v14H4zM4 10h16M8 3v5M16 3v5M8 14h3',
        'clipboard'=>'M9 4h6l1 2h3v15H5V6h3zM9 11h6M9 15h6',
        'shield'   => 'M12 3 4 6v6c0 4.5 3.4 8 8 9 4.6-1 8-4.5 8-9V6zM9 12l2 2 4-4',
        'search'   => 'M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14zM20 20l-3.5-3.5',
        'menu'     => 'M4 7h16M4 12h16M4 17h16',
        'theme'    => 'M12 3a9 9 0 1 0 0 18zM12 3a9 9 0 0 1 0 18',
        'logout'   => 'M15 4h4v16h-4M10 8l-4 4 4 4M6 12h11',
        'language' => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM3 12h18M12 3c2.5 2.5 3.8 5.5 3.8 9s-1.3 6.5-3.8 9c-2.5-2.5-3.8-5.5-3.8-9S9.5 5.5 12 3z',
        'chevron'  => 'm9 18 6-6-6-6',
        'info'     => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM12 11v5M12 7.5v.5',
        'warning'  => 'M12 3 2 20h20zM12 10v4M12 17v.5',
        'check'    => 'm5 12 5 5 9-10',
        'download' => 'M12 4v11M7 10l5 5 5-5M5 20h14',
    ];
    $d = $paths[$name] ?? $paths['info'];
    $flip = ($flip ?? false) && app()->getLocale() === 'ar';
@endphp
<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" @if($flip) style="transform: scaleX(-1)" @endif><path d="{{ $d }}"/></svg>
