{{--
    My profile (GODGY admin template)
    route: Admin.profile         GET
    form:  Admin.updateProfile   PUT (multipart) → redirect back with('status')
    Controller passes: $user (the signed-in admin)
    A new password needs the current one.
--}}
@extends('dashboard.layouts.app')

@section('title', __('My profile'))
@section('subtitle', __('Your name, contact details, photo and password'))

@section('content')
    @if ($errors->any())
        <div class="g-notice g-notice--warn" role="alert">
            @include('dashboard.partials.icon', ['name' => 'warning'])
            <div>
                <strong>{{ __('Some values need fixing before they can be saved:') }}</strong>
                <ul style="margin:4px 0 0;padding-inline-start:18px">
                    @foreach ($errors->all() as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            </div>
        </div>
    @endif

    <form method="POST" action="{{ route('Admin.updateProfile') }}" enctype="multipart/form-data" data-warn-unsaved>
        @csrf
        @method('PUT')

        <div class="g-split g-split--settings">
            <section class="g-panel" aria-labelledby="profile-title">
                <div class="g-panel__head">
                    <div>
                        <h2 class="g-h2" id="profile-title">{{ __('Account details') }}</h2>
                        <div class="g-sub">{{ $user->roles->pluck('name')->implode(' · ') }}</div>
                    </div>
                </div>
                <div class="g-panel__body g-stack">
                    <div style="display:flex;align-items:center;gap:14px">
                        @if ($user->image)
                            <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($user->image) }}" alt="" width="64" height="64" style="border-radius:50%;object-fit:cover">
                        @else
                            <span class="g-avatar" style="width:64px;height:64px;font-size:24px">{{ mb_substr($user->name ?? 'A', 0, 1) }}</span>
                        @endif
                        <label class="g-field" style="flex:1">{{ __('Photo') }}
                            <input class="g-input" type="file" name="image" accept="image/jpeg,image/png,image/webp">
                        </label>
                    </div>
                    <div class="g-grid g-grid--2" style="gap:10px">
                        <label class="g-field">{{ __('Name') }}
                            <input class="g-input" name="name" value="{{ old('name', $user->name) }}" required maxlength="120">
                        </label>
                        <label class="g-field">{{ __('Email') }}
                            <input class="g-input g-ltr" type="email" name="email" value="{{ old('email', $user->email) }}" required>
                        </label>
                        <label class="g-field">{{ __('Phone') }}
                            <input class="g-input g-ltr" name="phone" value="{{ old('phone', $user->phone) }}" maxlength="20">
                        </label>
                    </div>
                </div>
            </section>

            <section class="g-panel" aria-labelledby="password-title">
                <div class="g-panel__head">
                    <div>
                        <h2 class="g-h2" id="password-title">{{ __('Change password') }}</h2>
                        <div class="g-sub">{{ __('Leave empty to keep your current password') }}</div>
                    </div>
                </div>
                <div class="g-panel__body g-stack">
                    <label class="g-field">{{ __('Current password') }}
                        <input class="g-input g-ltr" type="password" name="current_password" autocomplete="current-password">
                    </label>
                    <label class="g-field">{{ __('New password') }}
                        <input class="g-input g-ltr" type="password" name="password" autocomplete="new-password" minlength="8">
                    </label>
                    <label class="g-field">{{ __('Confirm new password') }}
                        <input class="g-input g-ltr" type="password" name="password_confirmation" autocomplete="new-password">
                    </label>
                </div>
            </section>
        </div>

        <div style="display:flex;justify-content:flex-end;margin-top:16px">
            <button type="submit" class="g-btn g-btn--primary">{{ __('Save changes') }}</button>
        </div>
    </form>
@endsection
