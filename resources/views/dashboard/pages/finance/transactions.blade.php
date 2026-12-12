@extends('dashboard.layouts.app')
@section('title', __('Balance Movements'))

@section('content')
    <x-dashboard.page :title="__('Balance Movements') . ' — ' . $wallet->user?->name" :parent="__('Gym Owners Balances')" :parent-url="route('Admin.finance.wallets')">
        <p><strong>{{ __('Current balance') }}:</strong> {{ number_format($wallet->balance, 2) }}</p>

        <div class="table-responsive">
            <table class="table table-striped table-bordered text-center align-middle">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>{{ __('Type') }}</th>
                        <th>{{ __('Amount') }}</th>
                        <th>{{ __('Balance after') }}</th>
                        <th>{{ __('Description') }}</th>
                        <th>{{ __('Reference') }}</th>
                        <th>{{ __('Date') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($transactions as $tx)
                        <tr>
                            <td>{{ $tx->id }}</td>
                            <td>{{ $tx->type->label() }}</td>
                            <td class="{{ $tx->amount < 0 ? 'text-danger' : 'text-success' }}">{{ number_format($tx->amount, 2) }}</td>
                            <td>{{ number_format($tx->balance_after, 2) }}</td>
                            <td>{{ $tx->description }}</td>
                            <td>{{ $tx->reference_type }} {{ $tx->reference_id ? '#' . $tx->reference_id : '' }}</td>
                            <td>{{ $tx->created_at->format('Y-m-d H:i') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7">{{ __('Nothing!') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-3" style="direction: ltr;">{!! $transactions->links('pagination::bootstrap-5') !!}</div>
    </x-dashboard.page>
@endsection
