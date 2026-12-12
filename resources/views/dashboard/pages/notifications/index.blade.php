{{--
    Admin work queue (docs/NOTIFICATIONS.md §9)   route: Admin.notifications   ?status=open|handled|all &type=
    Controller passes: $notifications (paginator), $status, $type, $types, $counts, $admin
    Items leave the Open tab by themselves when the underlying item is resolved, or with "Mark handled".
--}}
@extends('dashboard.layouts.app')

@section('title', __('Notifications'))
@section('subtitle', __('Work waiting for the GODGY team'))

@section('content')
    <section class="g-panel g-panel--flush" aria-labelledby="queue-title">
        <div class="g-panel__head">
            <div>
                <h2 class="g-h2" id="queue-title">{{ __('Work queue') }}</h2>
                <div class="g-sub">{{ __('Open items are sorted by priority. An item past its deadline is raised to high.') }}</div>
            </div>
            <nav class="g-tabs" aria-label="{{ __('Filter by status') }}">
                @foreach (['open' => __('Open'), 'handled' => __('Handled'), 'all' => __('All')] as $key => $label)
                    <a href="{{ route('Admin.notifications', array_filter(['status' => $key, 'type' => $type])) }}" class="{{ $status === $key ? 'is-active' : '' }}"
                       @if ($status === $key) aria-current="true" @endif>{{ $label }}@isset($counts[$key]) ({{ $counts[$key] }})@endisset</a>
                @endforeach
            </nav>
            <form method="GET" action="{{ route('Admin.notifications') }}" class="g-panel__tools">
                <input type="hidden" name="status" value="{{ $status }}">
                <label class="g-sr-only" for="queue-type">{{ __('Type') }}</label>
                <select id="queue-type" name="type" onchange="this.form.submit()">
                    <option value="">{{ __('All types') }}</option>
                    @foreach ($types as $t)
                        <option value="{{ $t }}" @selected($type === $t)>{{ __('notify.queue_types.' . $t) === 'notify.queue_types.' . $t ? $t : __('notify.queue_types.' . $t) }}</option>
                    @endforeach
                </select>
            </form>
        </div>
        <div class="g-table-wrap">
            <table class="g-table">
                <thead>
                    <tr>
                        <th scope="col">{{ __('Priority') }}</th>
                        <th scope="col">{{ __('Item') }}</th>
                        <th scope="col">{{ __('Time') }}</th>
                        <th scope="col">{{ __('Deadline') }}</th>
                        <th scope="col">{{ $status === 'open' ? '' : __('Handled by') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($notifications as $n)
                        @php $read = $n->isReadBy($admin); @endphp
                        <tr id="queue-{{ $n->id }}" class="{{ $read ? 'is-read' : '' }}">
                            <td>
                                <span class="g-tag {{ $n->priority === 'high' ? 'g-tag--danger' : ($n->priority === 'normal' ? 'g-tag--warn' : '') }}">
                                    {{ ['high' => __('High'), 'normal' => __('Normal'), 'low' => __('Info')][$n->priority] ?? $n->priority }}
                                </span>
                            </td>
                            <td style="white-space:normal">
                                <a href="{{ route('Admin.notifications.open', $n) }}" class="{{ $read ? '' : 'is-strong' }}">{{ $n->title() }}</a>
                                <div class="g-muted" style="font-size:12px">{{ $n->body() }}</div>
                            </td>
                            <td class="g-muted g-ltr">{{ admin_time($n->created_at) }}</td>
                            <td class="g-muted g-ltr">
                                @if ($n->due_at)
                                    <span class="{{ ! $n->handled_at && $n->due_at->isPast() ? 'is-commission' : '' }}">{{ admin_time($n->due_at) }}</span>
                                @else
                                    —
                                @endif
                            </td>
                            <td>
                                @if ($n->handled_at)
                                    <span class="g-muted">{{ $n->handler?->name ?? __('System') }} · {{ admin_time($n->handled_at) }}</span>
                                @else
                                    <button type="button" class="g-btn g-btn--ghost g-btn--sm"
                                            data-action="{{ route('Admin.notifications.handle', $n) }}"
                                            data-confirm="{{ __('Mark this item as handled for the whole team?') }}"
                                            data-confirm-title="{{ __('Mark handled') }}"
                                            data-done="{{ __('Marked as handled.') }}"
                                            data-failed="{{ __('Something went wrong. Try again.') }}"
                                            @if ($status === 'open') data-remove="#queue-{{ $n->id }}" @endif>
                                        {{ __('Mark handled') }}
                                    </button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><div class="g-empty"><strong>{{ __('Nothing waiting') }}</strong>{{ __('New gyms, top-ups, ads and disputes appear here as soon as they arrive.') }}</div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($notifications->hasPages())
            <div style="direction:ltr;padding:12px 18px;border-top:1px solid var(--line)">{!! $notifications->links('pagination::bootstrap-5') !!}</div>
        @endif
        <div class="g-pop__foot" style="padding:12px 18px">
            <a href="{{ route('Admin.notifications.markAllRead') }}" class="g-btn g-btn--ghost g-btn--sm">{{ __('Read All') }}</a>
        </div>
    </section>
@endsection
