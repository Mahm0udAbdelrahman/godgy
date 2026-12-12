@extends('dashboard.layouts.app')
@section('title', __('Services & Commissions'))

@section('content')
    <x-dashboard.page :title="__('Services & Commissions')">
        <p class="text-muted">
            {{ __('Commission is a percentage of each confirmed operation, the same for every gym, deducted from the gym owner balance. A service works only when this switch and the gym owner switch are both on.') }}
        </p>

        <div class="table-responsive">
            <table class="table table-bordered text-center align-middle">
                <thead>
                    <tr>
                        <th>{{ __('Name (Arabic)') }}</th>
                        <th>{{ __('Name (English)') }}</th>
                        <th>{{ __('Type') }}</th>
                        <th>{{ __('Commission %') }}</th>
                        <th>{{ __('Sort') }}</th>
                        <th>{{ __('Visible') }}</th>
                        <th>{{ __('Gyms using it') }}</th>
                        <th>{{ __('Actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($services as $service)
                        <tr>
                            
                                <td><input form="svc-{{ $service->id }}" name="name_ar" value="{{ $service->name_ar }}" class="form-control" dir="rtl"></td>
                                <td><input form="svc-{{ $service->id }}" name="name_en" value="{{ $service->name_en }}" class="form-control"></td>
                                <td><select form="svc-{{ $service->id }}" name="kind" class="form-select">@foreach (\App\Enums\ServiceKindEnum::cases() as $kind)<option value="{{ $kind->value }}" @selected($service->kind->value === $kind->value)>{{ $kind->label() }}</option>@endforeach</select></td>
                                <td><input form="svc-{{ $service->id }}" name="commission_rate" type="number" step="0.01" value="{{ $service->commission_rate }}" class="form-control" style="width:100px"></td>
                                <td><input form="svc-{{ $service->id }}" name="sort" type="number" value="{{ $service->sort }}" class="form-control" style="width:80px"></td>
                                <td><input form="svc-{{ $service->id }}" type="checkbox" name="is_visible" value="1" @checked($service->is_visible)></td>
                                <td>{{ $service->gym_services_count }}</td>
                                <td><form id="svc-{{ $service->id }}" method="post" action="{{ route('Admin.services.update', $service) }}">@csrf @method('PUT')</form>
                                    @can('services-update')
                                        <button form="svc-{{ $service->id }}" class="btn btn-primary btn-sm">{{ __('Save') }}</button>
                                    @endcan
                                </td>
                            
                        </tr>
                    @endforeach
                    @can('services-create')
                        <tr class="table-light">
                            
                                <td><input form="svc-new" name="name_ar" class="form-control" dir="rtl" placeholder="{{ __('New service') }}" required></td>
                                <td><input form="svc-new" name="name_en" class="form-control" required></td>
                                <td><select form="svc-new" name="kind" class="form-select">@foreach (\App\Enums\ServiceKindEnum::cases() as $kind)<option value="{{ $kind->value }}" @selected('add_on' === $kind->value)>{{ $kind->label() }}</option>@endforeach</select></td>
                                <td><input form="svc-new" name="commission_rate" type="number" step="0.01" class="form-control" style="width:100px" required></td>
                                <td><input form="svc-new" name="sort" type="number" class="form-control" style="width:80px"></td>
                                <td><input form="svc-new" type="checkbox" name="is_visible" value="1" checked></td>
                                <td></td>
                                <td><form id="svc-new" method="post" action="{{ route('Admin.services.store') }}">@csrf</form><button form="svc-new" class="btn btn-success btn-sm">{{ __('Add') }}</button></td>
                            
                        </tr>
                    @endcan
                </tbody>
            </table>
        </div>
    </x-dashboard.page>
@endsection
