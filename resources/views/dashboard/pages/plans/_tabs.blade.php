{{-- Plans: the three read-only pages, one tab each. Expects $current (subscriptions|freezes|resales). --}}
<nav class="g-tabs g-tabs--wrap" aria-label="{{ __('Plans') }}">
    @foreach (['subscriptions' => __('Subscriptions'), 'freezes' => __('Freezes'), 'resales' => __('Resales')] as $page => $label)
        <a href="{{ route('Admin.plans.' . $page) }}" class="{{ $current === $page ? 'is-active' : '' }}"
           @if ($current === $page) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
