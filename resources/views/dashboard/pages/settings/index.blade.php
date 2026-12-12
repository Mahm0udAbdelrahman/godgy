@extends('dashboard.layouts.app')
@section('title', __('Settings'))

@section('content')
    <x-dashboard.page :title="__('Settings')">
        <form method="post" action="{{ route('Admin.settings.update') }}">
            @csrf @method('PUT')

            @foreach ($groups as $group => $items)
                <h6 class="mt-4 mb-3 border-bottom pb-2">{{ __('setting_labels.groups.' . $group) }}</h6>
                <div class="row g-3">
                    @foreach ($items as $item)
                        @php $key = $item['key']; @endphp
                        <div class="col-md-4">
                            @if ($item['type'] === 'bool')
                                <div class="form-check form-switch mt-4">
                                    <input type="hidden" name="{{ $key }}" value="0">
                                    <input class="form-check-input" type="checkbox" name="{{ $key }}" value="1" id="{{ $key }}" @checked($values[$key])>
                                    <label class="form-check-label" for="{{ $key }}">{{ __('setting_labels.' . $key) }}</label>
                                </div>
                            @else
                                <label class="form-label" for="{{ $key }}">{{ __('setting_labels.' . $key) }}</label>
                                <input class="form-control" id="{{ $key }}" name="{{ $key }}" value="{{ old($key, $values[$key]) }}"
                                    @if (in_array($item['type'], ['int', 'decimal'])) type="number" step="{{ $item['type'] === 'int' ? 1 : '0.01' }}" min="0" @endif>
                                @error($key) <small class="text-danger">{{ $message }}</small> @enderror
                            @endif
                        </div>
                    @endforeach
                </div>
            @endforeach

            @can('settings-update')
                <button class="btn btn-primary mt-4"><i class="fas fa-save"></i> {{ __('Save') }}</button>
            @endcan
        </form>
    </x-dashboard.page>
@endsection
