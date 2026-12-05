{{--
    Flash messages from controllers, shown as the template's toasts.
    Accepts Session::flash('message', ['type' => ..., 'text' => ...]),
    ->with('status'|'success'|'error') and validation errors.
--}}
@php
    $flash = session('message');
    if (! $flash && session('status')) $flash = ['type' => 'success', 'text' => session('status')];
    if (! $flash && session('success')) $flash = ['type' => 'success', 'text' => session('success')];
    if (! $flash && session('error')) $flash = ['type' => 'error', 'text' => session('error')];
    if (! $flash && isset($errors) && $errors->any()) $flash = ['type' => 'error', 'text' => $errors->first()];
@endphp
@if ($flash)
    <span hidden data-flash="{{ $flash['text'] ?? '' }}" @if (in_array($flash['type'] ?? 'success', ['error', 'danger', 'warning'], true)) data-flash-error @endif></span>
@endif
