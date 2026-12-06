@php
    $locale = app()->getLocale();
    $otherLocale = $locale === 'ar' ? 'en' : 'ar';
@endphp
<!doctype html>
<html lang="{{ $locale }}" dir="{{ $locale === 'ar' ? 'rtl' : 'ltr' }}" data-theme="system">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ __('Sign in') }} · GODGY Admin</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('admin/img/godgy-icon.svg') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400..800&family=Alexandria:wght@500;600;700;800&family=Vazirmatn:wght@400;500;600;700&display=swap">
    <link rel="stylesheet" href="{{ asset('admin/css/godgy-admin.css') }}?v={{ filemtime(public_path('admin/css/godgy-admin.css')) }}">
    <script>
        try { var t = localStorage.getItem('godgy-admin-theme'); if (t) document.documentElement.setAttribute('data-theme', t); } catch (e) {}
    </script>
    <style>
        .g-auth { min-height: 100vh; display: grid; place-items: center; padding: 24px 16px; }
        .g-auth__card { width: min(400px, 100%); padding: 28px; display: flex; flex-direction: column; gap: 18px; }
        .g-auth__brand { display: flex; align-items: center; gap: 10px; justify-content: center; padding: 0; }
        .g-auth__foot { display: flex; justify-content: center; font-size: 13px; }
    </style>
</head>
<body>
<main class="g-auth">
    <section class="g-panel g-auth__card" aria-labelledby="login-title">
        <div class="g-brand g-auth__brand">
            <img src="{{ asset('admin/img/godgy-icon.svg') }}" alt="">
            <span>
                <span class="g-brand__name">GODGY</span>
                <span class="g-brand__sub" style="display:block">{{ __('Admin console') }}</span>
            </span>
        </div>

        <div style="text-align:center">
            <h1 class="g-h1" id="login-title">{{ __('Sign in') }}</h1>
            <div class="g-sub">{{ __('Use your admin email and password') }}</div>
        </div>

        @php $msg = session('message'); @endphp
        @if ($errors->any() || session('error'))
            <div class="g-notice g-notice--warn" role="alert"><span>{{ $errors->first() ?: session('error') }}</span></div>
        @elseif ($msg)
            <div class="g-notice {{ ($msg['type'] ?? '') === 'error' ? 'g-notice--warn' : 'g-notice--success' }}" role="status"><span>{{ $msg['text'] ?? '' }}</span></div>
        @endif

        <form class="g-stack" action="{{ route('loginAction') }}" method="post">
            @csrf
            <label class="g-field">{{ __('Email') }}
                <input class="g-input g-ltr" type="email" name="email" value="{{ old('email') }}" required autocomplete="username" autofocus>
            </label>
            <label class="g-field">{{ __('Password') }}
                <input class="g-input g-ltr" type="password" name="password" required autocomplete="current-password">
            </label>
            <button type="submit" class="g-btn g-btn--primary" style="width:100%">{{ __('Sign in') }}</button>
        </form>

        <div class="g-auth__foot">
            <a href="{{ LaravelLocalization::getLocalizedURL($otherLocale, null, [], true) }}" hreflang="{{ $otherLocale }}">{{ $otherLocale === 'ar' ? 'العربية' : 'English' }}</a>
        </div>
    </section>
</main>
</body>
</html>
