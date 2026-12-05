{{-- Gym (place) fields, posted as gym[...]. Used when the admin creates a gym from the dashboard. --}}
<div class="row g-3">
    <div class="col-md-6">
        <label class="form-label">{{ __('Gym name (Arabic)') }}</label>
        <input type="text" name="gym[name_ar]" value="{{ old('gym.name_ar') }}" class="form-control" dir="rtl">
        @error('gym.name_ar') <small class="text-danger">{{ $message }}</small> @enderror
    </div>
    <div class="col-md-6">
        <label class="form-label">{{ __('Gym name (English)') }}</label>
        <input type="text" name="gym[name_en]" value="{{ old('gym.name_en') }}" class="form-control">
        @error('gym.name_en') <small class="text-danger">{{ $message }}</small> @enderror
    </div>

    <div class="col-md-6">
        <label class="form-label">{{ __('Governorate') }}</label>
        <select name="gym[city_id]" id="gym-city" class="form-select">
            <option value="">{{ __('Choose...') }}</option>
            @foreach ($cities as $city)
                <option value="{{ $city->id }}" @selected(old('gym.city_id') == $city->id)>
                    {{ $city->translated('name') }}{{ $city->is_active ? '' : ' (' . __('Off') . ')' }}
                </option>
            @endforeach
        </select>
        @error('gym.city_id') <small class="text-danger">{{ $message }}</small> @enderror
    </div>
    <div class="col-md-6">
        <label class="form-label">{{ __('Region') }}</label>
        <select name="gym[region_id]" id="gym-region" class="form-select">
            <option value="">{{ __('Choose...') }}</option>
            @foreach ($cities as $city)
                @foreach ($city->regions as $region)
                    <option value="{{ $region->id }}" data-city="{{ $city->id }}" @selected(old('gym.region_id') == $region->id)>
                        {{ $region->translated('name') }}
                    </option>
                @endforeach
            @endforeach
        </select>
        @error('gym.region_id') <small class="text-danger">{{ $message }}</small> @enderror
    </div>

    <div class="col-md-6">
        <label class="form-label">{{ __('Address') }}</label>
        <input type="text" name="gym[address]" value="{{ old('gym.address') }}" class="form-control">
        @error('gym.address') <small class="text-danger">{{ $message }}</small> @enderror
    </div>
    <div class="col-md-6">
        <label class="form-label">{{ __('Gym phone') }}</label>
        <input type="text" name="gym[phone]" value="{{ old('gym.phone') }}" class="form-control">
        @error('gym.phone') <small class="text-danger">{{ $message }}</small> @enderror
    </div>

    <div class="col-md-6">
        <label class="form-label">{{ __('Description (Arabic)') }}</label>
        <textarea name="gym[description_ar]" rows="3" class="form-control" dir="rtl">{{ old('gym.description_ar') }}</textarea>
    </div>
    <div class="col-md-6">
        <label class="form-label">{{ __('Description (English)') }}</label>
        <textarea name="gym[description_en]" rows="3" class="form-control">{{ old('gym.description_en') }}</textarea>
    </div>

    <div class="col-md-6">
        <label class="form-label">{{ __('Logo') }}</label>
        <input type="file" name="gym[logo]" class="form-control" accept="image/*">
        @error('gym.logo') <small class="text-danger">{{ $message }}</small> @enderror
    </div>
    <div class="col-md-6">
        <label class="form-label">{{ __('Cover') }}</label>
        <input type="file" name="gym[cover]" class="form-control" accept="image/*">
        @error('gym.cover') <small class="text-danger">{{ $message }}</small> @enderror
    </div>

    <div class="col-12">
        <div class="form-check form-switch">
            <input type="hidden" name="gym[approve]" value="0">
            <input class="form-check-input" type="checkbox" name="gym[approve]" value="1" id="gym-approve"
                @checked(old('gym.approve', '1') === '1')>
            <label class="form-check-label" for="gym-approve">{{ __('Approve the gym now (visible to trainees immediately)') }}</label>
        </div>
    </div>
</div>

@push('scripts')
    <script>
        // Show only the regions of the chosen governorate
        document.addEventListener('DOMContentLoaded', function () {
            const city = document.getElementById('gym-city');
            const region = document.getElementById('gym-region');
            const filter = () => {
                region.querySelectorAll('option[data-city]').forEach(o => {
                    o.hidden = o.dataset.city !== city.value;
                    if (o.hidden && o.selected) region.value = '';
                });
            };
            city.addEventListener('change', filter);
            filter();
        });
    </script>
@endpush
