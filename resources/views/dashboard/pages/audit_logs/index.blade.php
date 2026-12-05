@extends('dashboard.layouts.app')
@section('title', __('Audit Log'))

@section('content')
    <x-dashboard.page :title="__('Audit Log')">
        <x-slot:actions>
            <form method="get" class="flex gap-2">
                <input name="action" value="{{ request('action') }}" class="form-control" placeholder="{{ __('Action') }}">
                <button class="btn btn-secondary"><i class="fas fa-search"></i></button>
            </form>
        </x-slot:actions>

        <div class="table-responsive">
            <table class="table table-striped table-bordered align-middle" style="font-size: 13px">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>{{ __('Date') }}</th>
                        <th>{{ __('User') }}</th>
                        <th>{{ __('Action') }}</th>
                        <th>{{ __('Record') }}</th>
                        <th>{{ __('Before') }}</th>
                        <th>{{ __('After') }}</th>
                        <th>IP</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($logs as $log)
                        <tr>
                            <td>{{ $log->id }}</td>
                            <td>{{ $log->created_at->format('Y-m-d H:i') }}</td>
                            <td>{{ $log->user?->name ?? __('System') }}</td>
                            <td><code>{{ $log->action }}</code></td>
                            <td>{{ $log->auditable_type }} {{ $log->auditable_id ? '#' . $log->auditable_id : '' }}</td>
                            <td><small>{{ $log->old_values ? json_encode($log->old_values, JSON_UNESCAPED_UNICODE) : '' }}</small></td>
                            <td><small>{{ $log->new_values ? json_encode($log->new_values, JSON_UNESCAPED_UNICODE) : '' }}</small></td>
                            <td>{{ $log->ip_address }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center">{{ __('Nothing!') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-3" style="direction: ltr;">{!! $logs->withQueryString()->links('pagination::bootstrap-5') !!}</div>
    </x-dashboard.page>
@endsection
