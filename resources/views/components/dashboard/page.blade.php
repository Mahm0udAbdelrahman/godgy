@props(['title', 'parent' => null, 'parentUrl' => null])

{{-- Standard dashboard page (GODGY admin template): breadcrumb + one g-panel holding the content --}}
<nav class="g-crumbs" aria-label="{{ __('Breadcrumb') }}">
    <a href="{{ route('Admin.home') }}">{{ __('Home') }}</a>
    @if ($parent)
        <span aria-hidden="true">/</span>
        <a href="{{ $parentUrl }}">{{ $parent }}</a>
    @endif
    <span aria-hidden="true">/</span>
    <span aria-current="page">{{ $title }}</span>
</nav>

<section class="g-panel">
    @isset($actions)
        <div class="g-panel__head">
            <h2 class="g-h2">{{ $title }}</h2>
            <div class="g-panel__tools">{{ $actions }}</div>
        </div>
    @endisset
    <div class="g-panel__body">
        {{ $slot }}
    </div>
</section>
