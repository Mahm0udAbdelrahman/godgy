@extends('dashboard.layouts.app')
@section('title', __('Platform Revenue'))

@section('content')
    <x-dashboard.page :title="__('Platform Revenue')" :parent="__('Gym Owners Balances')" :parent-url="route('Admin.finance.wallets')">
        <x-slot:actions>
            <form method="get" class="flex gap-2">
                <select name="type" class="form-select">
                    <option value="">{{ __('All') }}</option>
                    @foreach (\App\Enums\PlatformTransactionTypeEnum::cases() as $type)
                        <option value="{{ $type->value }}" @selected(request('type') === $type->value)>{{ $type->label() }}</option>
                    @endforeach
                </select>
                <input type="date" name="from" value="{{ request('from') }}" class="form-control">
                <input type="date" name="to" value="{{ request('to') }}" class="form-control">
                <button class="btn btn-secondary"><i class="fas fa-filter"></i></button>
            </form>
        </x-slot:actions>

        <div class="row g-3 mb-4">
            @foreach ($totals as $type => $total)
                <div class="col-md-4">
                    <div class="card p-3 text-center">
                        <div class="text-muted">{{ \App\Enums\PlatformTransactionTypeEnum::from($type)->label() }}</div>
                        <h4 class="mb-0">{{ number_format($total, 2) }}</h4>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="table-responsive">
            <table class="table table-striped table-bordered text-center align-middle">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>{{ __('Type') }}</th>
                        <th>{{ __('Amount') }}</th>
                        <th>{{ __('Gym') }}</th>
                        <th>{{ __('User') }}</th>
                        <th>{{ __('Description') }}</th>
                        <th>{{ __('Date') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($transactions as $tx)
                        <tr>
                            <td>{{ $tx->id }}</td>
                            <td>{{ $tx->type->label() }}</td>
                            <td>{{ number_format($tx->amount, 2) }}</td>
                            <td>{{ $tx->gym?->name_ar }}</td>
                            <td>{{ $tx->user?->name }}</td>
                            <td>{{ $tx->description }}</td>
                            <td>{{ $tx->created_at->format('Y-m-d H:i') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7">{{ __('Nothing!') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-3" style="direction: ltr;">{!! $transactions->withQueryString()->links('pagination::bootstrap-5') !!}</div>
    </x-dashboard.page>
@endsection
