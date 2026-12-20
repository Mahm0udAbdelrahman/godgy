@extends('dashboard.layouts.app')
@section('title', __('Services & Commissions'))

@section('content')
    <x-dashboard.page :title="__('Services & Commissions')">
        @php
            $isPlan = $category === \App\Enums\ServiceCategoryEnum::SUBSCRIPTION;
            $kinds  = collect($category->kinds())->map(fn ($k) => \App\Enums\ServiceKindEnum::from($k));
        @endphp
        <p class="text-muted">
            {{ __('Commission is a percentage of each confirmed operation, the same for every gym, deducted from the gym owner balance. A service works only when this switch and the gym owner switch are both on.') }}
        </p>
        <p class="text-muted">
            {{ __('Gyms can only offer services from this list. Subscription services are priced in four windows (hype, mood, activity and any time) and each gym offers them monthly or quarterly; visit services are priced in three windows. Add a service to both sections to offer it both ways.') }}
        </p>

        <nav class="g-tabs mb-3" aria-label="{{ __('Catalog section') }}">
            @foreach (\App\Enums\ServiceCategoryEnum::cases() as $c)
                <a href="{{ route('Admin.services.index', ['category' => $c->value]) }}" class="{{ $category === $c ? 'is-active' : '' }}"
                   @if ($category === $c) aria-current="true" @endif>{{ $c->label() }} ({{ $counts[$c->value] ?? 0 }})</a>
            @endforeach
        </nav>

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
                                <td>
                                    @if ($isPlan)
                                        {{ __('Monthly or quarterly') }}
                                    @else
                                        <select form="svc-{{ $service->id }}" name="kind" class="form-select">@foreach ($kinds as $kind)<option value="{{ $kind->value }}" @selected($service->kind->value === $kind->value)>{{ $kind->label() }}</option>@endforeach</select>
                                    @endif
                                </td>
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
                                <td>
                                    @if ($isPlan)
                                        {{ __('Monthly or quarterly') }}
                                    @else
                                        <select form="svc-new" name="kind" class="form-select">@foreach ($kinds as $kind)<option value="{{ $kind->value }}" @selected('add_on' === $kind->value)>{{ $kind->label() }}</option>@endforeach</select>
                                    @endif
                                    <label class="d-block small mt-1"><input form="svc-new" type="checkbox" name="add_twin" value="1">
                                        {{ $isPlan ? __('Also add to visit services') : __('Also add to subscription services') }}</label>
                                </td>
                                <td><input form="svc-new" name="commission_rate" type="number" step="0.01" class="form-control" style="width:100px" required></td>
                                <td><input form="svc-new" name="sort" type="number" class="form-control" style="width:80px"></td>
                                <td><input form="svc-new" type="checkbox" name="is_visible" value="1" checked></td>
                                <td></td>
                                <td><form id="svc-new" method="post" action="{{ route('Admin.services.store') }}">@csrf<input type="hidden" name="category" value="{{ $category->value }}"></form><button form="svc-new" class="btn btn-success btn-sm">{{ __('Add') }}</button></td>
                            
                        </tr>
                    @endcan
                </tbody>
            </table>
        </div>
    </x-dashboard.page>
@endsection
