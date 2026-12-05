@extends('dashboard.layouts.app')
@section('title', __('Locations'))

@section('content')
    <x-dashboard.page :title="__('Locations')">
        <p class="text-muted">{{ __('The service works only in governorates whose switch is on. Gyms in a closed governorate are hidden from trainees.') }}</p>

        <div class="row g-4">
            <div class="col-lg-4">
                <h6>{{ __('Countries') }}</h6>
                <table class="table table-sm table-bordered align-middle">
                    @foreach ($countries as $country)
                        <tr>
                            <td><a href="?country_id={{ $country->id }}">{{ $country->name_ar }}</a> ({{ $country->code }})</td>
                            <td class="text-center">{{ $country->cities_count }}</td>
                            <td class="text-center">
                                <form method="post" action="{{ route('Admin.locations.toggle', ['country', $country->id]) }}">
                                    @csrf
                                    <button class="btn btn-sm btn-{{ $country->is_active ? 'success' : 'secondary' }}" @cannot('locations-update') disabled @endcannot>
                                        {{ $country->is_active ? __('On') : __('Off') }}
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </table>

                @can('locations-create')
                    <h6 class="mt-4">{{ __('Add') }}</h6>
                    <form method="post" action="{{ route('Admin.locations.store') }}" class="flex flex-col gap-2">
                        @csrf
                        <select name="kind" class="form-select" id="location-kind">
                            <option value="city">{{ __('Governorate') }}</option>
                            <option value="region">{{ __('Region') }}</option>
                            <option value="country">{{ __('Country') }}</option>
                        </select>
                        <input name="name_ar" class="form-control" placeholder="{{ __('Name (Arabic)') }}" dir="rtl" required>
                        <input name="name_en" class="form-control" placeholder="{{ __('Name (English)') }}" required>
                        <input name="code" class="form-control" placeholder="{{ __('Country code (EG)') }}">
                        <select name="country_id" class="form-select">
                            <option value="">{{ __('Country (for a governorate)') }}</option>
                            @foreach ($countries as $country)
                                <option value="{{ $country->id }}">{{ $country->name_ar }}</option>
                            @endforeach
                        </select>
                        <select name="city_id" class="form-select">
                            <option value="">{{ __('Governorate (for a region)') }}</option>
                            @foreach ($cities as $city)
                                <option value="{{ $city->id }}">{{ $city->name_ar }}</option>
                            @endforeach
                        </select>
                        <button class="btn btn-success">{{ __('Add') }}</button>
                    </form>
                @endcan
            </div>

            <div class="col-lg-4">
                <h6>{{ __('Governorates') }}</h6>
                <table class="table table-sm table-bordered align-middle">
                    @foreach ($cities as $city)
                        <tr>
                            <td><a href="?country_id={{ request('country_id') }}&city_id={{ $city->id }}">{{ $city->name_ar }}</a> <small>{{ $city->name_en }}</small></td>
                            <td class="text-center">{{ $city->regions_count }}</td>
                            <td class="text-center">
                                <form method="post" action="{{ route('Admin.locations.toggle', ['city', $city->id]) }}">
                                    @csrf
                                    <button class="btn btn-sm btn-{{ $city->is_active ? 'success' : 'secondary' }}" @cannot('locations-update') disabled @endcannot>
                                        {{ $city->is_active ? __('On') : __('Off') }}
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </table>
            </div>

            <div class="col-lg-4">
                <h6>{{ __('Regions') }}</h6>
                @if ($regions->isEmpty())
                    <p class="text-muted">{{ __('Choose a governorate to see its regions.') }}</p>
                @endif
                <table class="table table-sm table-bordered align-middle">
                    @foreach ($regions as $region)
                        <tr>
                            <td>{{ $region->name_ar }} <small>{{ $region->name_en }}</small></td>
                            <td class="text-center">
                                <form method="post" action="{{ route('Admin.locations.toggle', ['region', $region->id]) }}">
                                    @csrf
                                    <button class="btn btn-sm btn-{{ $region->is_active ? 'success' : 'secondary' }}" @cannot('locations-update') disabled @endcannot>
                                        {{ $region->is_active ? __('On') : __('Off') }}
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </table>
            </div>
        </div>
    </x-dashboard.page>
@endsection
