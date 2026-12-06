{{--
    GODGY Admin — main layout (from the GODGY Admin Blade template)
    Every dashboard page: @extends('dashboard.layouts.app')
      @section('title', __('Overview'))           browser tab + topbar heading
      @section('subtitle', '...')                 optional line under the heading
      @section('topbar-actions') ... @endsection  optional buttons on the topbar
      @section('content') ... @endsection         the page
      @push('css') / @push('scripts')             optional page CSS / JS
    $adminCounts comes from App\Http\View\Composers\AdminCountsComposer.
--}}
@php
    $locale = app()->getLocale();
    $isRtl = $locale === 'ar';
@endphp
<!doctype html>
<html lang="{{ $locale }}" dir="{{ $isRtl ? 'rtl' : 'ltr' }}" data-theme="system">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title') · GODGY Admin</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('admin/img/godgy-icon.svg') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400..800&family=Alexandria:wght@500;600;700;800&family=Vazirmatn:wght@400;500;600;700&display=swap">
    {{-- Font Awesome is still used by icons inside existing pages --}}
    <link rel="stylesheet" href="{{ asset('dashboard/assets/fonts/fontawesome.css') }}">
    <link rel="stylesheet" href="{{ asset('admin/css/godgy-admin.css') }}?v={{ filemtime(public_path('admin/css/godgy-admin.css')) }}">
    <link rel="stylesheet" href="{{ asset('admin/css/godgy-compat.css') }}?v={{ filemtime(public_path('admin/css/godgy-compat.css')) }}">
    {{-- Apply the browser-saved theme before paint, so there is no flash. --}}
    <script>
        try { var t = localStorage.getItem('godgy-admin-theme'); if (t) document.documentElement.setAttribute('data-theme', t); } catch (e) {}
    </script>
    @stack('css')
</head>
<body>
<div class="g-app">
    @include('dashboard.layouts.sidebar')

    <main class="g-main" id="main">
        @include('dashboard.layouts.topbar')

        <div class="g-content">
            @include('dashboard.layouts.flash')

            @yield('content')
        </div>
    </main>
</div>

{{-- Shared confirmation dialog used by data-confirm / data-reason actions --}}
<dialog class="g-dialog" id="g-confirm" aria-labelledby="g-confirm-title">
    <form method="dialog">
        <div class="g-dialog__title" id="g-confirm-title" data-dialog-title></div>
        <p class="g-dialog__text" data-dialog-text></p>
        <label class="g-field" data-dialog-reason hidden>
            <span data-dialog-reason-label></span>
            <textarea class="g-input" rows="3"></textarea>
            <span class="g-error" hidden>{{ __('Please write a short reason.') }}</span>
        </label>
        <div class="g-dialog__actions">
            <button class="g-btn g-btn--ghost" value="cancel">{{ __('Cancel') }}</button>
            <button class="g-btn g-btn--primary" value="ok" data-dialog-ok data-default="{{ __('Confirm') }}">{{ __('Confirm') }}</button>
        </div>
    </form>
</dialog>

<div class="g-toasts" aria-live="polite"></div>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="{{ asset('admin/js/godgy-admin.js') }}?v={{ filemtime(public_path('admin/js/godgy-admin.js')) }}" defer></script>
@stack('scripts')
</body>
</html>
