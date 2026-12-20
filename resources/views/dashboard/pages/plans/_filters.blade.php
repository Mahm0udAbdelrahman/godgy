{{--
    Gym + status filters. Expects $route, $filters, $gyms, $statuses (enum cases); optional $extra
    (['name' => ..., 'label' => ..., 'options' => [value => label]]) and $search (placeholder).
--}}
<section class="g-panel" aria-label="{{ __('Filters') }}">
    <form method="GET" action="{{ route($route) }}" class="g-panel__body g-filters">
        <label class="g-field">
            {{ __('Gym') }}
            <select class="g-input" name="gym_id">
                <option value="">{{ __('All gyms') }}</option>
                @foreach ($gyms as $g)
                    <option value="{{ $g->id }}" @selected((string) ($filters['gym_id'] ?? '') === (string) $g->id)>{{ $g->name_ar ?: $g->name_en }}</option>
                @endforeach
            </select>
        </label>
        <label class="g-field">
            {{ __('Status') }}
            <select class="g-input" name="status">
                <option value="">{{ __('All') }}</option>
                @foreach ($statuses as $s)
                    <option value="{{ $s->value }}" @selected(($filters['status'] ?? '') === $s->value)>{{ $s->label() }}</option>
                @endforeach
            </select>
        </label>
        @isset($extra)
            <label class="g-field">
                {{ $extra['label'] }}
                <select class="g-input" name="{{ $extra['name'] }}">
                    <option value="">{{ __('All') }}</option>
                    @foreach ($extra['options'] as $value => $label)
                        <option value="{{ $value }}" @selected(($filters[$extra['name']] ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
        @endisset
        @isset($search)
            <label class="g-field">
                {{ __('Search') }}
                <input class="g-input" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="{{ $search }}">
            </label>
        @endisset
        <div class="g-filters__actions">
            <button type="submit" class="g-btn g-btn--primary">{{ __('Filter') }}</button>
            @if (array_filter($filters))
                <a class="g-btn g-btn--ghost" href="{{ route($route) }}">{{ __('Clear') }}</a>
            @endif
        </div>
    </form>
</section>
