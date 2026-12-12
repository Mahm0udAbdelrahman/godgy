@extends('dashboard.layouts.app')
@section('title', __('Add Gym'))

@section('content')
    <div class="pc-container">
        <div class="pc-content">

            <!-- Page Header -->
            <div class="page-header">
                <div class="page-block">
                    <div class="page-header-title">
                        <h5 class="mb-0 font-medium">{{ __('Add Gym') }}</h5>
                    </div>
                    <ul class="breadcrumb">
                        <li class="breadcrumb-item"><a href="{{ route('Admin.home') }}">{{ __('Home') }}</a></li>
                        <li class="breadcrumb-item"><a href="{{ route('Admin.gyms.index') }}">{{ __('Gyms') }}</a></li>
                        <li class="breadcrumb-item" aria-current="page">{{ __('Add Gym') }}</li>
                    </ul>
                </div>
            </div>

            <!-- Main Content -->
            <div class="row mb-5">
                <div class="col-12">
                    <form method="post" action="{{ route('Admin.gyms.store') }}" enctype="multipart/form-data"
                        class="p-3 rounded shadow-lg bg-white">
                        @csrf
                        <div class="card border-0">
                            <div class="card-header bg-primary text-white rounded-top">
                                <h5 class="mb-0">{{ __('Add Gym') }}</h5>
                            </div>
                            <div class="card-body">
                                <h5 class="mb-3 border-bottom pb-2">{{ __('Owner account') }}</h5>
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label for="name" class="form-label">{{ __('Owner name') }}</label>
                                        <input type="text" name="name" id="name" value="{{ old('name') }}"
                                            class="form-control" placeholder="{{ __('Enter the owner name') }}">
                                        @error('name')
                                            <small class="text-danger">{{ $message }}</small>
                                        @enderror
                                    </div>

                                    <div class="col-md-6">
                                        <label for="email" class="form-label">{{ __('Login email') }}</label>
                                        <input type="email" name="email" value="{{ old('email') }}" id="email"
                                            class="form-control" placeholder="{{ __('Enter the owner email') }}">
                                        @error('email')
                                            <small class="text-danger">{{ $message }}</small>
                                        @enderror
                                    </div>


                                    <div class="col-md-6">
                                        <label for="phone" class="form-label">{{ __('Owner phone') }}</label>
                                        <input type="number" name="phone" value="{{ old('phone') }}" id="phone"
                                            class="form-control" placeholder="{{ __('Enter the owner phone') }}">
                                        @error('phone')
                                            <small class="text-danger">{{ $message }}</small>
                                        @enderror
                                    </div>

                                    <div class="col-md-6">
                                        <label for="image" class="form-label">{{ __('Owner photo') }}</label>
                                        <input type="file" name="image" value="{{ old('image') }}" id="image"
                                            class="form-control" placeholder="{{ __('Enter the owner photo') }}">
                                        @error('image')
                                            <small class="text-danger">{{ $message }}</small>
                                        @enderror
                                    </div>

                                    <div class="col-md-6">
                                        <label for="is_active" class="form-label">{{ __('Account active') }}</label>
                                        <select class="form-select" name="is_active" id="is_active">
                                            <option value="" {{ old('is_active') === null ? 'selected' : '' }}>
                                                {{ __('Choose is_active...') }}</option>
                                            <option value="0" {{ old('is_active') === '0' ? 'selected' : '' }}>
                                                {{ __('UnActive') }}</option>
                                            <option value="1" {{ old('is_active') === '1' ? 'selected' : '' }}>
                                                {{ __('Active') }}</option>
                                        </select>
                                        @error('is_active')
                                            <small class="text-danger">{{ $message }}</small>
                                        @enderror
                                    </div>

                                  

                                    <div class="col-md-6">
                                        <label for="password" class="form-label">{{ __('Login password') }}</label>
                                        <input type="password" name="password" value="{{ old('password') }}" id="password"
                                            class="form-control" placeholder="{{ __('Enter the owner password') }}">
                                        @error('password')
                                            <small class="text-danger">{{ $message }}</small>
                                        @enderror
                                    </div>



                                </div>

                                <h5 class="mt-5 mb-3 border-bottom pb-2">{{ __('Gym details') }}</h5>
                                @include('dashboard.pages.gyms._gym_fields')
                            </div>
                            <div class="card-footer text-end bg-light rounded-bottom">
                                <button type="submit" class="btn btn-primary px-4">{{ __('Save') }}</button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

        </div>
    </div>
@endsection
