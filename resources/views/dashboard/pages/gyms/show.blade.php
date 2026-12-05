@extends('dashboard.layouts.app')
@section('title', __('Show Gym'))

@section('content')
<div class="pc-container">
    <div class="pc-content">

        <!-- Page Header -->
        <div class="page-header">
            <div class="page-block">
                <div class="page-header-title">
                    <h5 class="mb-0 font-medium">{{ __('Show Gym') }}</h5>
                </div>
                <ul class="breadcrumb">
                    <li class="breadcrumb-item"><a href="{{ route('Admin.home') }}">{{ __('Home') }}</a></li>
                    <li class="breadcrumb-item"><a href="{{ route('Admin.gyms.index') }}">{{ __('gyms') }}</a></li>
                    <li class="breadcrumb-item" aria-current="page">{{ $gym->name }}</li>
                </ul>
            </div>
        </div>

        <!-- Gym Details -->
        <div class="row mb-5">
            <div class="col-12 col-xl-8 offset-xl-2">
                <div class="card p-4 bg-white shadow-lg rounded">

                    <h4 class="mb-4">{{ __('Gym Details') }}</h4>

                    <table class="table table-bordered">
                        <tbody>
                            <tr>
                                <th>{{ __('Name') }}</th>
                                <td>{{ $gym->name }}</td>
                            </tr>
                            <tr>
                                <th>{{ __('Email') }}</th>
                                <td>{{ $gym->email }}</td>
                            </tr>
                            <tr>
                                <th>{{ __('Phone') }}</th>
                                <td>{{ $gym->phone }}</td>
                            </tr>
                        
                            <tr>
                                <th>{{ __('Active') }}</th>
                                <td>{{ $gym->is_active == 1 ? __('Active') : __('Unactive') }}</td>
                            </tr>

                            <tr>
                                <th>{{ __('balance') }}</th>
                                <td>{{ $gym->wallet->balance ?? 0 }}</td>
                            </tr>

                            <tr>

                            <!-- Add more fields here if needed -->
                            <tr>
                                <th>{{ __('Created At') }}</th>
                                <td>{{ $gym->created_at->format('Y-m-d H:i') }}</td>
                            </tr>
                            <tr>
                                <th>{{ __('Updated At') }}</th>
                                <td>{{ $gym->updated_at->format('Y-m-d H:i') }}</td>
                            </tr>
                        </tbody>
                    </table>

                    <div class="flex justify-between items-center mt-4 mb-2">
                        <h5 class="mb-0">{{ __('Owned gyms') }}</h5>
                        @can('gyms-create')
                            <a href="{{ route('Admin.gyms.addGym', $gym) }}" class="btn btn-primary btn-sm">
                                <i class="fas fa-add"></i> {{ __('Add Gym') }}
                            </a>
                        @endcan
                    </div>
                    <table class="table table-bordered text-center align-middle">
                        <tbody>
                            @forelse ($gym->ownedGyms as $place)
                                <tr>
                                    <td>{{ $place->name_ar }}<br><small>{{ $place->name_en }}</small></td>
                                    <td>{{ $place->city?->name_ar }}</td>
                                    <td>@include('dashboard.partials.status', ['status' => $place->status])</td>
                                    <td>
                                        @can('gym_requests-show')
                                            <a href="{{ route('Admin.gym_requests.show', $place) }}" class="btn btn-warning btn-sm"><i class="fas fa-eye"></i></a>
                                        @endcan
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="4">{{ __('Nothing!') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>

                    <div class="mt-4">
                        <a href="{{ route('Admin.gyms.index') }}" class="btn btn-secondary">
                            <i class="fas fa-arrow-left"></i> {{ __('Back to Gyms') }}
                        </a>
                    </div>

                </div>
            </div>
        </div>

    </div>
</div>
@endsection
