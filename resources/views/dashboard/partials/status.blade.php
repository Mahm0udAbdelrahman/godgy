{{-- Coloured tag for any status enum (GODGY g-tag) --}}
@php
    $value = $status instanceof \BackedEnum ? $status->value : (string) $status;
@endphp
<span class="g-tag {{ status_tag($status) }}">{{ $status instanceof \BackedEnum && method_exists($status, 'label') ? $status->label() : __($value) }}</span>
