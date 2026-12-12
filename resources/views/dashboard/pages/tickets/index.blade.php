{{--
    A6 · Support & audit log (GODGY admin template)   route: Admin.tickets.index   ?status=&ticket=
    Controller passes: $status, $counts, $tickets (paginator), $ticket (selected SupportTicket|null), $audit (latest 8 AuditLog)
    Reply: form POST Admin.tickets.reply (message, close) → redirect back with a toast
    Close: JSON DELETE Admin.tickets.destroy
--}}
@extends('dashboard.layouts.app')

@php use App\Enums\TicketStatusEnum; @endphp

@section('title', __('Support & audit log'))
@section('subtitle', __('Answer tickets and track every sensitive action'))

@section('topbar-actions')
    <nav class="g-tabs" aria-label="{{ __('Filter by status') }}">
        @foreach (TicketStatusEnum::cases() as $s)
            <a href="{{ route('Admin.tickets.index', ['status' => $s->value]) }}" class="{{ $status === $s->value ? 'is-active' : '' }}"
               @if ($status === $s->value) aria-current="true" @endif>{{ $s->label() }} ({{ $counts[$s->value] ?? 0 }})</a>
        @endforeach
    </nav>
@endsection

@section('content')
    <div class="g-support">
        <div class="g-queue-list" aria-label="{{ __('Tickets') }}">
            @forelse ($tickets as $t)
                <a href="{{ route('Admin.tickets.index', array_filter(['status' => $status, 'ticket' => $t->id, 'page' => request('page')])) }}"
                   class="g-queue-item {{ $ticket && $ticket->id === $t->id ? 'is-active' : '' }}">
                    <span class="g-queue-item__top">
                        <span class="g-queue-item__when g-ltr">#{{ $t->id }}</span>
                        <span class="g-queue-item__when">{{ $t->updated_at->diffForHumans() }}</span>
                    </span>
                    <span class="g-queue-item__name" style="font-size:13px">{{ $t->subject }}</span>
                    <span class="g-queue-item__meta">{{ $t->user?->name }} · {{ $t->user?->type?->label() }} · {{ trans_choice(':count message|:count messages', $t->messages_count, ['count' => $t->messages_count]) }}</span>
                </a>
            @empty
                <div class="g-panel g-empty"><strong>{{ __('No tickets here') }}</strong>{{ __('New tickets from trainees and owners appear here.') }}</div>
            @endforelse
            @if ($tickets->hasPages())
                <div style="direction:ltr">{!! $tickets->withQueryString()->links('pagination::simple-bootstrap-5') !!}</div>
            @endif
        </div>

        @if ($ticket)
            <section class="g-panel g-thread" aria-labelledby="ticket-title">
                <div class="g-panel__head">
                    <div style="min-width:0">
                        <h2 class="g-h2" id="ticket-title">{{ $ticket->subject }}</h2>
                        <div class="g-sub">
                            #{{ $ticket->id }} · {{ $ticket->user?->name }} · <span class="g-ltr">{{ $ticket->user?->phone ?: $ticket->user?->email }}</span>
                            · <span class="g-tag {{ status_tag($ticket->status) }}">{{ $ticket->status->label() }}</span>
                        </div>
                    </div>
                    @if ($ticket->status !== TicketStatusEnum::CLOSED)
                        @can('tickets-delete')
                            <button type="button" class="g-btn g-btn--ghost g-btn--sm"
                                    data-action="{{ route('Admin.tickets.destroy', $ticket) }}" data-method="DELETE"
                                    data-confirm="{{ __('The person can still reply, which reopens the ticket.') }}"
                                    data-confirm-title="{{ __('Close ticket') }}"
                                    data-done="{{ __('Ticket closed.') }}"
                                    data-failed="{{ __('Couldn’t close the ticket. Try again.') }}"
                                    data-reload>
                                {{ __('Close ticket') }}
                            </button>
                        @endcan
                    @endif
                </div>
                <div class="g-thread__msgs">
                    @foreach ($ticket->messages as $m)
                        <div class="g-msg {{ $m->is_admin ? 'is-mine' : '' }}">
                            <div>{!! nl2br(e($m->message)) !!}</div>
                            @if ($m->attachment)
                                <a href="{{ asset('storage/' . $m->attachment) }}" target="_blank" rel="noopener" style="color:inherit;text-decoration:underline">{{ __('Attachment') }}</a>
                            @endif
                            <div class="g-msg__meta">{{ $m->user?->name }} · {{ admin_time($m->created_at) }}</div>
                        </div>
                    @endforeach
                </div>
                @if ($ticket->status !== TicketStatusEnum::CLOSED)
                    @can('tickets-update')
                        <form class="g-thread__reply" method="POST" action="{{ route('Admin.tickets.reply', $ticket) }}" style="flex-wrap:wrap">
                            @csrf
                            <label class="g-sr-only" for="reply">{{ __('Reply') }}</label>
                            <input class="g-input" id="reply" name="message" required maxlength="5000" placeholder="{{ __('Write a reply…') }}" autocomplete="off" style="flex:1;min-width:200px">
                            <button type="submit" class="g-btn g-btn--primary">{{ __('Send') }}</button>
                            <label class="g-muted" style="display:flex;gap:6px;align-items:center;font-size:12px;width:100%">
                                <input type="checkbox" name="close" value="1"> {{ __('Close the ticket after replying') }}
                            </label>
                        </form>
                    @endcan
                @endif
            </section>
        @else
            <div class="g-panel g-empty"><strong>{{ __('Pick a ticket') }}</strong>{{ __('The conversation will show here.') }}</div>
        @endif

        @can('audit_logs-index')
            <section class="g-panel g-panel--flush" aria-labelledby="audit-title">
                <div class="g-panel__head">
                    <h2 class="g-h2" id="audit-title">{{ __('Audit log') }}</h2>
                    <a href="{{ route('Admin.audit_logs.index') }}">{{ __('Full log') }}</a>
                </div>
                <ul class="g-audit">
                    @forelse ($audit as $a)
                        <li>
                            <div>
                                <div class="g-audit__what">{{ __(\Illuminate\Support\Str::headline($a->action)) }}@if ($a->auditable_type) · {{ $a->auditable_type }} #{{ $a->auditable_id }}@endif</div>
                                <div class="g-audit__who">{{ $a->user?->name ?? __('System') }} · {{ admin_time($a->created_at) }}</div>
                            </div>
                        </li>
                    @empty
                        <li><div class="g-audit__what g-muted">{{ __('Nothing logged yet.') }}</div></li>
                    @endforelse
                </ul>
            </section>
        @endcan
    </div>
@endsection
