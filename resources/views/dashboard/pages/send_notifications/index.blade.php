@extends('dashboard.layouts.app')
@section('title', __('Send Notification'))

@section('content')
    <x-dashboard.page :title="__('Send Notification')">
        <x-slot:actions>
            @can('send_notifications-create')
                <a href="{{ route('Admin.send_notifications.create') }}" class="btn btn-primary"><i class="fas fa-add"></i> {{ __('New Notification') }}</a>
            @endcan
        </x-slot:actions>

        <div class="table-responsive">
            <table class="table table-striped table-bordered text-center">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>{{ __('Audience') }}</th>
                        <th>{{ __('Title') }}</th>
                        <th>{{ __('Recipients') }}</th>
                        <th>{{ __('Sent By') }}</th>
                        <th>{{ __('Date') }}</th>
                        <th>{{ __('Actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($data as $item)
                        <tr>
                            <td>{{ $item->id }}</td>
                            <td>{{ __($item->audience) }}</td>
                            <td>{{ $item->title_ar }}<br><small>{{ $item->title_en }}</small></td>
                            <td>{{ $item->recipients }}</td>
                            <td>{{ $item->sender?->name }}</td>
                            <td>{{ $item->created_at->format('Y-m-d H:i') }}</td>
                            <td>
                                @can('send_notifications-delete')
                                    <form method="post" action="{{ route('Admin.send_notifications.destroy', $item->id) }}">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-danger btn-sm"><i class="far fa-trash-alt"></i></button>
                                    </form>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7">{{ __('Nothing!') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-3" style="direction: ltr;">{!! $data->links('pagination::bootstrap-5') !!}</div>
    </x-dashboard.page>
@endsection
