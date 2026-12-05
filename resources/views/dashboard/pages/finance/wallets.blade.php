@extends('dashboard.layouts.app')
@section('title', __('Gym Owners Balances'))

@section('content')
    <x-dashboard.page :title="__('Gym Owners Balances')">
        <x-slot:actions>
            <form method="get" class="flex gap-2">
                <input name="search" value="{{ request('search') }}" class="form-control" placeholder="{{ __('Search') }}">
                <label class="flex items-center gap-1"><input type="checkbox" name="low" value="1" @checked(request('low'))> {{ __('Low balance only') }}</label>
                <button class="btn btn-secondary"><i class="fas fa-search"></i></button>
            </form>
            <a href="{{ route('Admin.finance.revenue') }}" class="btn btn-primary">{{ __('Platform revenue') }}</a>
        </x-slot:actions>

        <div class="table-responsive">
            <table class="table table-striped table-bordered text-center align-middle">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>{{ __('Owner') }}</th>
                        <th>{{ __('Balance') }}</th>
                        <th>{{ __('Last low-balance alert') }}</th>
                        <th>{{ __('Actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($wallets as $wallet)
                        <tr>
                            <td>{{ $wallet->id }}</td>
                            <td>{{ $wallet->user?->name }} @if ($wallet->user?->trashed()) <span class="badge bg-danger">{{ __('Deleted') }}</span> @endif<br><small>{{ $wallet->user?->email }}</small></td>
                            <td><strong>{{ number_format($wallet->balance, 2) }}</strong></td>
                            <td>{{ $wallet->low_balance_notified_at?->format('Y-m-d H:i') ?? '—' }}</td>
                            <td><a href="{{ route('Admin.finance.transactions', $wallet) }}" class="btn btn-warning btn-sm"><i class="fas fa-list"></i> {{ __('Movements') }}</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="5">{{ __('Nothing!') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-3" style="direction: ltr;">{!! $wallets->withQueryString()->links('pagination::bootstrap-5') !!}</div>
    </x-dashboard.page>
@endsection
