@extends('dashboard.layouts.app')
@section('title', __('Show Trainee'))

@section('content')
<div class="pc-container">
    <div class="pc-content">

        <!-- Page Header -->
        <div class="page-header">
            <div class="page-block">
                <div class="page-header-title">
                    <h5 class="mb-0 font-medium">{{ __('Show Trainee') }}</h5>
                </div>
                <ul class="breadcrumb">
                    <li class="breadcrumb-item"><a href="{{ route('Admin.home') }}">{{ __('Home') }}</a></li>
                    <li class="breadcrumb-item"><a href="{{ route('Admin.trainees.index') }}">{{ __('Trainees') }}</a></li>
                    <li class="breadcrumb-item" aria-current="page">{{ $trainee->name }}</li>
                </ul>
            </div>
        </div>

        <!-- Trainee Details -->
        <div class="row mb-5">
            <div class="col-12 col-xl-8 offset-xl-2">
                <div class="card p-4 bg-white shadow-lg rounded">

                    <h4 class="mb-4">{{ __('Trainee Details') }}</h4>

                    <table class="table table-bordered">
                        <tbody>
                            <tr>
                                <th>{{ __('Name') }}</th>
                                <td>{{ $trainee->name }}</td>
                            </tr>
                            <tr>
                                <th>{{ __('Email') }}</th>
                                <td>{{ $trainee->email }}</td>
                            </tr>
                            <tr>
                                <th>{{ __('Phone') }}</th>
                                <td>{{ $trainee->phone }}</td>
                            </tr>
                            
                            <tr>
                                <th>{{ __('Active') }}</th>
                                <td>{{ $trainee->is_active == 1 ? __('Active') : __('Unactive') }}</td>
                            </tr>
                            <!-- Add more fields here if needed -->
                            <tr>
                                <th>{{ __('Created At') }}</th>
                                <td>{{ $trainee->created_at->format('Y-m-d H:i') }}</td>
                            </tr>
                            <tr>
                                <th>{{ __('Updated At') }}</th>
                                <td>{{ $trainee->updated_at->format('Y-m-d H:i') }}</td>
                            </tr>
                        </tbody>
                    </table>

                    <div class="mt-4">
                        <a href="{{ route('Admin.trainees.index') }}" class="btn btn-secondary">
                            <i class="fas fa-arrow-left"></i> {{ __('Back to trainees') }}
                        </a>
                    </div>

                </div>
            </div>
        </div>

    </div>
</div>
@endsection
