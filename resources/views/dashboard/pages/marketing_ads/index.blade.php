@extends('dashboard.layouts.app')
@section('title', __('Marketing & Reports'))

@section('content')
    <x-dashboard.page :title="__('Marketing & Reports')">
        <x-slot:actions>
            <form method="get">
                <select name="status" class="form-select" onchange="this.form.submit()">
                    <option value="">{{ __('All') }}</option>
                    @foreach (\App\Enums\MarketingAdStatusEnum::cases() as $status)
                        <option value="{{ $status->value }}" @selected(request('status') === $status->value)>{{ $status->label() }}</option>
                    @endforeach
                </select>
            </form>
        </x-slot:actions>

        @if ($pendingOffers->isNotEmpty())
            <h6 class="mb-2">{{ __("Today's offers waiting for transfer confirmation") }}</h6>
            <div class="table-responsive mb-5">
                <table class="table table-striped table-bordered text-center align-middle">
                    <thead>
                        <tr>
                            <th>{{ __('Gym') }}</th>
                            <th>{{ __('Offers') }}</th>
                            <th>{{ __('Days') }}</th>
                            <th>{{ __('Fee') }}</th>
                            <th>{{ __('Payment') }}</th>
                            <th>{{ __('Date') }}</th>
                            <th>{{ __('Actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($pendingOffers as $batch)
                            @php($first = $batch->first())
                            <tr>
                                <td>{{ $first->gym?->name_ar }}<br><small>{{ $first->gym?->owner?->name }} — {{ $first->gym?->owner?->phone }}</small></td>
                                <td class="text-start">
                                    @foreach ($batch as $offer)
                                        <div>{{ $offer->title }} — <strong>{{ number_format($offer->price) }}</strong> {{ __('EGP') }}</div>
                                    @endforeach
                                </td>
                                <td>{{ $first->duration_days }}</td>
                                <td>{{ number_format($first->publishing_fee, 2) }}</td>
                                <td>
                                    {{ __('enums.' . $first->payment_method) }}<br>
                                    <small class="g-ltr">{{ $first->transfer_reference }}</small>
                                    @if ($first->receipt)<br><a href="{{ asset('storage/' . $first->receipt) }}" target="_blank">{{ __('Receipt') }}</a>@endif
                                </td>
                                <td>{{ $first->created_at->format('Y-m-d H:i') }}</td>
                                <td>
                                    @can('marketing_ads-update')
                                        <form method="post" action="{{ route('Admin.offers.publish', $first) }}" class="mb-1">
                                            @csrf
                                            <button class="btn btn-success btn-sm w-100">{{ __('Publish') }}</button>
                                        </form>
                                        <form method="post" action="{{ route('Admin.offers.reject', $first) }}" class="flex gap-1">
                                            @csrf
                                            <input name="note" class="form-control form-control-sm" placeholder="{{ __('Note') }}">
                                            <button class="btn btn-danger btn-sm">{{ __('Reject') }}</button>
                                        </form>
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <div class="table-responsive">
            <table class="table table-striped table-bordered text-center align-middle">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>{{ __('Advertiser') }}</th>
                        <th>{{ __('Ad') }}</th>
                        <th>{{ __('Fee') }}</th>
                        <th>{{ __('Payment') }}</th>
                        <th>{{ __('Status') }}</th>
                        <th>{{ __('Views') }}</th>
                        <th>{{ __('Actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($ads as $ad)
                        <tr>
                            <td>{{ $ad->id }}</td>
                            <td>{{ $ad->user?->name }}<br><small>{{ $ad->user?->type?->label() }} — {{ $ad->contact_phone }}</small></td>
                            <td class="text-start">
                                @if ($ad->image)<img src="{{ asset('storage/' . $ad->image) }}" style="height:50px" class="rounded mb-1"><br>@endif
                                <strong>{{ $ad->title }}</strong><br><small>{{ \Illuminate\Support\Str::limit($ad->description, 120) }}</small>
                            </td>
                            <td>{{ number_format($ad->fee, 2) }}</td>
                            <td>
                                {{ $ad->payment_method->label() }}<br>
                                <small>{{ $ad->transfer_reference }}</small>
                                @if ($ad->receipt)<a href="{{ asset('storage/' . $ad->receipt) }}" target="_blank">{{ __('Receipt') }}</a>@endif
                            </td>
                            <td>@include('dashboard.partials.status', ['status' => $ad->status])<br><small>{{ $ad->expires_at?->format('Y-m-d') }}</small></td>
                            <td>{{ $ad->views }}</td>
                            <td>
                                @if ($ad->status === \App\Enums\MarketingAdStatusEnum::PENDING)
                                    @can('marketing_ads-update')
                                        <form method="post" action="{{ route('Admin.marketing_ads.publish', $ad) }}" class="mb-1">
                                            @csrf
                                            <button class="btn btn-success btn-sm w-100">{{ __('Publish') }}</button>
                                        </form>
                                        <form method="post" action="{{ route('Admin.marketing_ads.reject', $ad) }}" class="flex gap-1">
                                            @csrf
                                            <input name="note" class="form-control form-control-sm" placeholder="{{ __('Note') }}">
                                            <button class="btn btn-danger btn-sm">{{ __('Reject') }}</button>
                                        </form>
                                    @endcan
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8">{{ __('Nothing!') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-3" style="direction: ltr;">{!! $ads->withQueryString()->links('pagination::bootstrap-5') !!}</div>

        <h6 class="mt-5">{{ __('Open reports') }}</h6>
        <table class="table table-sm table-bordered align-middle">
            <thead><tr><th>{{ __('User') }}</th><th>{{ __('On') }}</th><th>{{ __('Reason') }}</th><th>{{ __('Date') }}</th><th></th></tr></thead>
            <tbody>
                @forelse ($reports as $report)
                    <tr>
                        <td>{{ $report->user?->name }}</td>
                        <td>{{ __($report->reportable_type) }} #{{ $report->reportable_id }} — {{ $report->reportable?->title ?? $report->reportable?->name_ar }}</td>
                        <td>{{ $report->reason }}<br><small>{{ $report->details }}</small></td>
                        <td>{{ $report->created_at->format('Y-m-d') }}</td>
                        <td>
                            @can('marketing_ads-update')
                                <form method="post" action="{{ route('Admin.reports.close', $report) }}">@csrf<button class="btn btn-sm btn-secondary">{{ __('Close') }}</button></form>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5">{{ __('Nothing!') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </x-dashboard.page>
@endsection
