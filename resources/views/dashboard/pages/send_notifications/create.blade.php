@extends('dashboard.layouts.app')
@section('title', __('New Notification'))

@section('content')
    <x-dashboard.page :title="__('New Notification')" :parent="__('Send Notification')" :parent-url="route('Admin.send_notifications.index')">
        <form method="post" action="{{ route('Admin.send_notifications.store') }}">
            @csrf
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label">{{ __('Audience') }}</label>
                    <select name="audience" class="form-select">
                        <option value="all">{{ __('Everyone') }}</option>
                        <option value="trainee" @selected(old('audience') === 'trainee')>{{ __('Trainees') }}</option>
                        <option value="owner" @selected(old('audience') === 'owner')>{{ __('Gym owners') }}</option>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">{{ __('Title (Arabic)') }}</label>
                    <input name="title_ar" value="{{ old('title_ar') }}" class="form-control" dir="rtl">
                    @error('title_ar') <small class="text-danger">{{ $message }}</small> @enderror
                </div>
                <div class="col-md-6">
                    <label class="form-label">{{ __('Title (English)') }}</label>
                    <input name="title_en" value="{{ old('title_en') }}" class="form-control">
                    @error('title_en') <small class="text-danger">{{ $message }}</small> @enderror
                </div>
                <div class="col-md-6">
                    <label class="form-label">{{ __('Body (Arabic)') }}</label>
                    <textarea name="body_ar" rows="4" class="form-control" dir="rtl">{{ old('body_ar') }}</textarea>
                    @error('body_ar') <small class="text-danger">{{ $message }}</small> @enderror
                </div>
                <div class="col-md-6">
                    <label class="form-label">{{ __('Body (English)') }}</label>
                    <textarea name="body_en" rows="4" class="form-control">{{ old('body_en') }}</textarea>
                    @error('body_en') <small class="text-danger">{{ $message }}</small> @enderror
                </div>
            </div>
            <button class="btn btn-primary mt-3"><i class="fas fa-paper-plane"></i> {{ __('Send') }}</button>
        </form>
    </x-dashboard.page>
@endsection
