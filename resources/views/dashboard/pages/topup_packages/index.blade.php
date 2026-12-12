@extends('dashboard.layouts.app')
@section('title', __('Top-up Packages'))

@section('content')
    <x-dashboard.page :title="__('Top-up Packages')">
        <p class="text-muted">{{ __('The packages gym owners can buy. Price is what the owner transfers, credit is what is added to his balance.') }}</p>

        <div class="table-responsive">
            <table class="table table-bordered text-center align-middle">
                <thead>
                    <tr>
                        <th>{{ __('Name (Arabic)') }}</th>
                        <th>{{ __('Name (English)') }}</th>
                        <th>{{ __('Price') }}</th>
                        <th>{{ __('Credit') }}</th>
                        <th>{{ __('Sort') }}</th>
                        <th>{{ __('Recommended') }}</th>
                        <th>{{ __('Active') }}</th>
                        <th>{{ __('Actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($packages as $package)
                        <tr>
                            
                                <td><input form="pkg-{{ $package->id }}" name="name_ar" value="{{ $package->name_ar }}" class="form-control" dir="rtl"></td>
                                <td><input form="pkg-{{ $package->id }}" name="name_en" value="{{ $package->name_en }}" class="form-control"></td>
                                <td><input form="pkg-{{ $package->id }}" name="price" type="number" step="0.01" value="{{ $package->price }}" class="form-control"></td>
                                <td><input form="pkg-{{ $package->id }}" name="credit" type="number" step="0.01" value="{{ $package->credit }}" class="form-control"></td>
                                <td><input form="pkg-{{ $package->id }}" name="sort" type="number" value="{{ $package->sort }}" class="form-control" style="width:80px"></td>
                                <td><input form="pkg-{{ $package->id }}" type="checkbox" name="is_recommended" value="1" @checked($package->is_recommended)></td>
                                <td><input form="pkg-{{ $package->id }}" type="checkbox" name="is_active" value="1" @checked($package->is_active)></td>
                                <td><form id="pkg-{{ $package->id }}" method="post" action="{{ route('Admin.topup_packages.update', $package) }}">@csrf @method('PUT')</form>
                                    @can('topup_packages-update')
                                        <button form="pkg-{{ $package->id }}" class="btn btn-primary btn-sm">{{ __('Save') }}</button>
                                    @endcan
                                </td>
                            
                        </tr>
                    @endforeach
                    @can('topup_packages-create')
                        <tr class="table-light">
                            
                                <td><input form="pkg-new" name="name_ar" class="form-control" dir="rtl" placeholder="{{ __('New package') }}" required></td>
                                <td><input form="pkg-new" name="name_en" class="form-control" required></td>
                                <td><input form="pkg-new" name="price" type="number" step="0.01" class="form-control" required></td>
                                <td><input form="pkg-new" name="credit" type="number" step="0.01" class="form-control" required></td>
                                <td><input form="pkg-new" name="sort" type="number" class="form-control" style="width:80px"></td>
                                <td><input form="pkg-new" type="checkbox" name="is_recommended" value="1"></td>
                                <td><input form="pkg-new" type="checkbox" name="is_active" value="1" checked></td>
                                <td><form id="pkg-new" method="post" action="{{ route('Admin.topup_packages.store') }}">@csrf</form><button form="pkg-new" class="btn btn-success btn-sm">{{ __('Add') }}</button></td>
                            
                        </tr>
                    @endcan
                </tbody>
            </table>
        </div>
    </x-dashboard.page>
@endsection
