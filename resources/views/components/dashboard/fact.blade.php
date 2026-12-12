@props(['label'])

{{-- One label / value row inside a <table class="g-table g-facts"> --}}
<tr>
    <th scope="row">{{ $label }}</th>
    <td {{ $attributes }}>{{ $slot }}</td>
</tr>
