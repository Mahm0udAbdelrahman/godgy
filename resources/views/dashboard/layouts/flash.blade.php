{{--
    Flash messages from controllers, shown as the template's toasts.
    Controllers queue them with $this->flash() / $this->done(); validation errors show too.
--}}
@php
    $flash = session('message');
    if (! $flash && isset($errors) && $errors->any()) $flash = ['type' => 'error', 'text' => $errors->first()];
@endphp
@if ($flash)
    <span hidden data-flash="{{ $flash['text'] ?? '' }}" @if (in_array($flash['type'] ?? 'success', ['error', 'danger', 'warning'], true)) data-flash-error @endif></span>
@endif
