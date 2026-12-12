@extends('dashboard.layouts.app')
@section('title', $ticket->subject)

@section('content')
    <x-dashboard.page :title="$ticket->subject" :parent="__('Support Tickets')" :parent-url="route('Admin.tickets.index')">
        <p>
            <strong>{{ $ticket->user?->name }}</strong> — {{ $ticket->user?->email }} — {{ $ticket->user?->phone }}
            @include('dashboard.partials.status', ['status' => $ticket->status])
        </p>

        <div class="flex flex-col gap-2 mb-4">
            @foreach ($ticket->messages as $message)
                <div class="p-3 rounded {{ $message->is_admin ? 'bg-light-primary ms-5' : 'bg-light me-5' }}" style="border:1px solid #eee">
                    <small class="text-muted">{{ $message->user?->name }} — {{ $message->created_at->format('Y-m-d H:i') }}</small>
                    <div>{!! nl2br(e($message->message)) !!}</div>
                    @if ($message->attachment)
                        <a href="{{ asset('storage/' . $message->attachment) }}" target="_blank">{{ __('Attachment') }}</a>
                    @endif
                </div>
            @endforeach
        </div>

        @if ($ticket->status !== \App\Enums\TicketStatusEnum::CLOSED)
            @can('tickets-update')
                <form method="post" action="{{ route('Admin.tickets.reply', $ticket) }}">
                    @csrf
                    <textarea name="message" rows="4" class="form-control" required placeholder="{{ __('Your reply') }}"></textarea>
                    <label class="mt-2 flex items-center gap-1"><input type="checkbox" name="close" value="1"> {{ __('Close the ticket after replying') }}</label>
                    <button class="btn btn-primary mt-2"><i class="fas fa-reply"></i> {{ __('Reply') }}</button>
                </form>
            @endcan
        @endif
    </x-dashboard.page>
@endsection
