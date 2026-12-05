@extends('dashboard.layouts.app')
@section('title', $gym->name_ar)

@section('content')
    <x-dashboard.page :title="$gym->name_ar" :parent="__('Gym Review')" :parent-url="route('Admin.gym_requests.index')">
        <x-slot:actions>
            @can('gym_requests-update')
                @if ($gym->status !== \App\Enums\GymStatusEnum::APPROVED && $gym->status !== \App\Enums\GymStatusEnum::SUSPENDED)
                    <form method="post" action="{{ route('Admin.gym_requests.approve', $gym) }}">
                        @csrf
                        <button class="btn btn-success"><i class="fas fa-check"></i> {{ __('Approve') }}</button>
                    </form>
                @endif
                @if ($gym->status === \App\Enums\GymStatusEnum::PENDING)
                    <form method="post" action="{{ route('Admin.gym_requests.reject', $gym) }}" class="flex gap-2">
                        @csrf
                        <input name="reason" class="form-control" placeholder="{{ __('Rejection reason') }}" required>
                        <button class="btn btn-danger"><i class="fas fa-times"></i> {{ __('Reject') }}</button>
                    </form>
                @endif
                @if (in_array($gym->status, [\App\Enums\GymStatusEnum::APPROVED, \App\Enums\GymStatusEnum::SUSPENDED]))
                    <form method="post" action="{{ route('Admin.gym_requests.toggle', $gym) }}">
                        @csrf
                        <button class="btn btn-{{ $gym->status === \App\Enums\GymStatusEnum::SUSPENDED ? 'success' : 'danger' }}">
                            {{ $gym->status === \App\Enums\GymStatusEnum::SUSPENDED ? __('Re-activate') : __('Suspend') }}
                        </button>
                    </form>
                @endif
            @endcan
        </x-slot:actions>

        <div class="row g-4">
            <div class="col-lg-6">
                <table class="table table-bordered">
                    <tr><th>{{ __('Status') }}</th><td>@include('dashboard.partials.status', ['status' => $gym->status]) {{ $gym->rejection_reason }}</td></tr>
                    <tr><th>{{ __('Name') }}</th><td>{{ $gym->name_ar }} / {{ $gym->name_en }}</td></tr>
                    <tr><th>{{ __('Owner') }}</th><td>{{ $gym->owner?->name }} — {{ $gym->owner?->email }} — {{ $gym->owner?->phone }}</td></tr>
                    <tr><th>{{ __('Owner balance') }}</th><td>{{ number_format($gym->owner?->wallet?->balance ?? 0, 2) }}</td></tr>
                    <tr><th>{{ __('Phone') }}</th><td>{{ $gym->phone }}</td></tr>
                    <tr><th>{{ __('Location') }}</th><td>{{ $gym->country?->name_ar }} / {{ $gym->city?->name_ar }} / {{ $gym->region?->name_ar }}<br>{{ $gym->address }}</td></tr>
                    <tr><th>{{ __('Open') }}</th><td>{{ $gym->is_open ? __('Yes') : __('No') }}</td></tr>
                    <tr><th>{{ __('Switches') }}</th><td>
                        {{ __('Freeze') }}: {{ $gym->freeze_enabled ? '✔' : '✘' }} |
                        {{ __('Negotiation') }}: {{ $gym->negotiation_enabled ? '✔' : '✘' }} |
                        {{ __('Sale') }}: {{ $gym->sale_enabled ? '✔' : '✘' }}
                    </td></tr>
                    <tr><th>{{ __('Rating') }}</th><td>{{ $gym->rating_avg }} ({{ $gym->rating_count }})</td></tr>
                    <tr><th>{{ __('Description') }}</th><td>{{ $gym->description_ar }}<br>{{ $gym->description_en }}</td></tr>
                </table>

                <h6 class="mt-4">{{ __('Branches') }}</h6>
                <ul>@forelse ($gym->branches as $b)<li>{{ $b->name }} — {{ $b->address }}</li>@empty<li>—</li>@endforelse</ul>

                <h6 class="mt-4">{{ __('Equipment') }}</h6>
                <ul>@foreach ($gym->equipment ?? [] as $e)<li>{{ __("enums.$e") }}</li>@endforeach @foreach ($gym->equipmentItems as $e)<li>{{ $e->name }} × {{ $e->quantity }}</li>@endforeach</ul>

                <h6 class="mt-4">{{ __('Staff') }}</h6>
                <ul>@forelse ($gym->staff as $s)<li>{{ $s->user?->name }} — {{ $s->role->label() }}</li>@empty<li>—</li>@endforelse</ul>
            </div>

            <div class="col-lg-6">
                <div class="flex flex-wrap gap-2 mb-3">
                    @foreach (array_filter([$gym->logo, $gym->cover]) as $img)
                        <img src="{{ asset('storage/' . $img) }}" style="height:90px" class="rounded">
                    @endforeach
                    @foreach ($gym->images as $img)
                        <img src="{{ asset('storage/' . $img->path) }}" style="height:90px" class="rounded">
                    @endforeach
                </div>

                <h6>{{ __('Services') }}</h6>
                <table class="table table-sm table-bordered text-center">
                    <thead><tr><th>{{ __('Service') }}</th><th>{{ __('Peak') }}</th><th>{{ __('Mid') }}</th><th>{{ __('Off-peak') }}</th><th>{{ __('Active') }}</th></tr></thead>
                    <tbody>
                        @forelse ($gym->services->reject(fn ($s) => $s->isSubscription()) as $service)
                            <tr>
                                <td>{{ $service->displayName() }} <small>({{ __("enums." . $service->kind->value) }})</small></td>
                                @foreach (['peak', 'mid', 'off_peak'] as $tier)
                                    @php $t = $service->tier($tier); @endphp
                                    <td>{{ $t ? $t->price . ' (' . substr($t->starts_at, 0, 5) . '-' . substr($t->ends_at, 0, 5) . ')' : '—' }}</td>
                                @endforeach
                                <td>{{ $service->is_active ? '✔' : '✘' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5">—</td></tr>
                        @endforelse
                    </tbody>
                </table>

                <h6>{{ __('Subscriptions') }}</h6>
                <table class="table table-sm table-bordered text-center">
                    <thead><tr><th>{{ __('Type') }}</th><th>{{ __('Peak') }}</th><th>{{ __('Mid') }}</th><th>{{ __('Off-peak') }}</th></tr></thead>
                    <tbody>
                        @forelse ($gym->plans as $plan)
                            <tr>
                                <td>{{ $plan->type->label() }}</td>
                                @foreach (['peak', 'mid', 'off_peak'] as $tier)
                                    @php $t = $plan->tier($tier); @endphp
                                    <td>{{ $t ? $t->price . ' (' . substr($t->starts_at, 0, 5) . '-' . substr($t->ends_at, 0, 5) . ')' : '—' }}</td>
                                @endforeach
                            </tr>
                        @empty
                            <tr><td colspan="4">—</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </x-dashboard.page>
@endsection
