{{--
    A4 · Commissions, packages & fees (GODGY admin template)
    route: Admin.settings.commissions          GET
    form:  Admin.settings.commissions.update   PUT → redirect back with('status')
    Controller passes: $values (all settings), $services (Service catalog), $packages (TopupPackage)
    Field names: rates[<service id>] · packages[<id>][name_ar|name_en|price|credit] · setting keys by name
--}}
@extends('dashboard.layouts.app')

@section('title', __('Commissions, packages & fees'))
@section('subtitle', __('Rates apply to every gym without exception and are deducted from the owner’s package'))

@section('topbar-actions')
    <a class="g-btn g-btn--ghost" href="{{ route('Admin.settings.index') }}">
        @include('dashboard.partials.icon', ['name' => 'settings'])
        {{ __('All settings') }}
    </a>
@endsection

@section('content')
    @php
        $pct = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
        $num = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
        $canRates = auth()->user()->can('services-update');
        $canPackages = auth()->user()->can('topup_packages-update');
        $canSave = auth()->user()->can('settings-update');
    @endphp

    @if ($errors->any())
        <div class="g-notice g-notice--warn" role="alert">
            @include('dashboard.partials.icon', ['name' => 'warning'])
            <div>
                <strong>{{ __('Some values need fixing before they can be saved:') }}</strong>
                <ul style="margin:4px 0 0;padding-inline-start:18px">
                    @foreach ($errors->all() as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            </div>
        </div>
    @endif

    <form method="POST" action="{{ route('Admin.settings.commissions.update') }}" data-warn-unsaved>
        @csrf
        @method('PUT')

        <div class="g-split g-split--settings">
            <div class="g-stack">
                <section class="g-panel g-panel--flush" aria-labelledby="rates-title">
                    <div class="g-panel__head">
                        <div>
                            <h2 class="g-h2" id="rates-title">{{ __('Commission rate per service') }}</h2>
                            <div class="g-sub">{{ __('Deducted automatically on each confirmed operation') }}</div>
                        </div>
                    </div>
                    @foreach ($services as $s)
                        <div class="g-setting">
                            <div class="g-setting__text">
                                <label class="g-setting__name" for="rate-{{ $s->id }}">{{ $s->name_ar }} <span class="g-muted" style="font-weight:500">· {{ $s->name_en }}</span></label>
                                <div class="g-setting__note">{{ $s->kind->label() }}@unless ($s->is_visible) · {{ __('Hidden') }}@endunless</div>
                            </div>
                            <span class="g-unit {{ $canRates ? '' : 'is-locked' }}">
                                <input id="rate-{{ $s->id }}" name="rates[{{ $s->id }}]" type="number" inputmode="decimal" min="0" max="100" step="0.5"
                                       value="{{ old('rates.'.$s->id, $pct($s->commission_rate)) }}" @unless ($canRates) readonly aria-readonly="true" @endunless>
                                <span>%</span>
                            </span>
                        </div>
                    @endforeach
                </section>

                @php
                    $percentRow = function (string $key, string $label, string $note) use ($pct, $values) {
                        return ['key' => $key, 'label' => $label, 'note' => $note, 'value' => old($key, $pct($values[$key]))];
                    };
                @endphp
                <section class="g-panel g-panel--flush" aria-labelledby="freeze-title">
                    <div class="g-panel__head">
                        <div>
                            <h2 class="g-h2" id="freeze-title">{{ __('Freeze') }}</h2>
                            <div class="g-sub">{{ __('A freeze starts at once; the gym collects the fee when it unfreezes the plan') }}</div>
                        </div>
                    </div>
                    @foreach ([
                        $percentRow('freeze_fee_rate', __('Freeze fee'), __('Share of the daily price charged per frozen day')),
                        $percentRow('freeze_platform_share', __('Freeze · platform share'), __('Taken from the gym’s package when it confirms the unfreeze')),
                    ] as $row)
                        <div class="g-setting">
                            <div class="g-setting__text">
                                <label class="g-setting__name" for="{{ $row['key'] }}">{{ $row['label'] }}</label>
                                <div class="g-setting__note">{{ $row['note'] }}</div>
                            </div>
                            <span class="g-unit"><input id="{{ $row['key'] }}" name="{{ $row['key'] }}" type="number" inputmode="decimal" min="0" max="100" step="0.5" value="{{ $row['value'] }}"><span>%</span></span>
                        </div>
                    @endforeach
                    <div class="g-setting">
                        <div class="g-setting__text">
                            <label class="g-setting__name" for="freeze_packages">{{ __('Freeze lengths') }}</label>
                            <div class="g-setting__note">{{ __('Days a trainee can pick, separated by commas (1–30)') }}</div>
                        </div>
                        <span class="g-unit"><input id="freeze_packages" name="freeze_packages" class="g-ltr" inputmode="numeric" value="{{ old('freeze_packages', $values['freeze_packages']) }}" style="width:110px"><span>{{ __('days') }}</span></span>
                    </div>
                </section>

                <section class="g-panel g-panel--flush" aria-labelledby="resale-title">
                    <div class="g-panel__head">
                        <div>
                            <h2 class="g-h2" id="resale-title">{{ __('Resale') }}</h2>
                            <div class="g-sub">{{ __('The gym collects both fees in cash; the platform fee comes only from its package') }}</div>
                        </div>
                    </div>
                    @foreach ([
                        $percentRow('sale_buyer_fee_rate', __('Resale · buyer fee'), __('Added on top of the sale price')),
                        $percentRow('sale_seller_fee_rate', __('Resale · seller fee'), __('Deducted from the seller’s share')),
                        $percentRow('sale_platform_rate', __('Resale · platform fee'), __('Taken from the gym’s package on each sale')),
                        $percentRow('resale_min_accept_percent', __('Resale · auto-accept'), __('A buyer’s offer at or above this share of the asking price is accepted')),
                    ] as $row)
                        <div class="g-setting">
                            <div class="g-setting__text">
                                <label class="g-setting__name" for="{{ $row['key'] }}">{{ $row['label'] }}</label>
                                <div class="g-setting__note">{{ $row['note'] }}</div>
                            </div>
                            <span class="g-unit"><input id="{{ $row['key'] }}" name="{{ $row['key'] }}" type="number" inputmode="decimal" min="0" max="100" step="0.5" value="{{ $row['value'] }}"><span>%</span></span>
                        </div>
                    @endforeach
                </section>

                <section class="g-panel g-panel--flush" aria-labelledby="renewal-title">
                    <div class="g-panel__head"><h2 class="g-h2" id="renewal-title">{{ __('Renewal') }}</h2></div>
                    <div class="g-setting">
                        <div class="g-setting__text">
                            <label class="g-setting__name" for="renewal_window_days">{{ __('Renewal window') }}</label>
                            <div class="g-setting__note">{{ __("Renew shows only in the plan's last days") }}</div>
                        </div>
                        <span class="g-unit"><input id="renewal_window_days" name="renewal_window_days" type="number" inputmode="numeric" min="0" max="30" step="1" value="{{ old('renewal_window_days', $values['renewal_window_days']) }}"><span>{{ __('days') }}</span></span>
                    </div>
                </section>
            </div>

            <div class="g-stack">
                <section class="g-panel" aria-labelledby="packages-title">
                    <div class="g-panel__head">
                        <h2 class="g-h2" id="packages-title">{{ __('Top-up packages') }}</h2>
                        @can('topup_packages-index')
                            <a href="{{ route('Admin.topup_packages.index') }}">{{ __('Manage') }}</a>
                        @endcan
                    </div>
                    <div class="g-panel__body g-stack">
                        @forelse ($packages as $p)
                            <fieldset class="g-grid g-grid--2" style="gap:10px;border:0;padding:0;margin:0" @disabled(! $canPackages)>
                                <label class="g-field">{{ __('Name (Arabic)') }} @unless ($p->is_active)<span class="g-tag g-tag--danger">{{ __('Disabled') }}</span>@endunless
                                    <input class="g-input" name="packages[{{ $p->id }}][name_ar]" dir="rtl" lang="ar" value="{{ old('packages.'.$p->id.'.name_ar', $p->name_ar) }}" required>
                                </label>
                                <label class="g-field">{{ __('Name (English)') }}
                                    <input class="g-input" name="packages[{{ $p->id }}][name_en]" dir="ltr" lang="en" value="{{ old('packages.'.$p->id.'.name_en', $p->name_en) }}" required>
                                </label>
                                <label class="g-field">{{ __('Price (EGP)') }}
                                    <input class="g-input g-ltr" name="packages[{{ $p->id }}][price]" type="number" min="1" step="0.01" value="{{ old('packages.'.$p->id.'.price', $num($p->price)) }}" required>
                                </label>
                                <label class="g-field">{{ __('Credit added (EGP)') }}
                                    <input class="g-input g-ltr" name="packages[{{ $p->id }}][credit]" type="number" min="1" step="0.01" value="{{ old('packages.'.$p->id.'.credit', $num($p->credit)) }}" required>
                                </label>
                            </fieldset>
                            @unless ($loop->last)<hr style="margin:0">@endunless
                        @empty
                            <p class="g-muted" style="margin:0">{{ __('No packages yet.') }}</p>
                        @endforelse
                        <div class="g-grid g-grid--2" style="gap:10px">
                            <label class="g-field">{{ __('Low-balance alert at (EGP)') }}
                                <input class="g-input g-ltr" name="low_balance_threshold" type="number" min="0" step="1" value="{{ old('low_balance_threshold', $num($values['low_balance_threshold'])) }}">
                            </label>
                            <label class="g-field">{{ __('Repeat the alert every (hours)') }}
                                <input class="g-input g-ltr" name="low_balance_repeat_hours" type="number" min="1" max="168" step="1" value="{{ old('low_balance_repeat_hours', $values['low_balance_repeat_hours']) }}">
                            </label>
                            <label class="g-field">{{ __('Welcome credit for new gym owners (EGP)') }}
                                <input class="g-input g-ltr" name="owner_signup_credit" type="number" min="0" step="1" value="{{ old('owner_signup_credit', $num($values['owner_signup_credit'])) }}">
                                <small class="g-setting__note">{{ __('Added once to the package when an owner signs up. 0 = off.') }}</small>
                            </label>
                        </div>
                    </div>
                </section>

                <section class="g-panel" aria-labelledby="marketing-title">
                    <div class="g-panel__head"><h2 class="g-h2" id="marketing-title">{{ __('Marketing & ads') }}</h2></div>
                    <div class="g-panel__body g-stack">
                        <label class="g-setting" style="padding:0;border:0;min-height:0">
                            <span class="g-setting__text">
                                <span class="g-setting__name" style="display:block">{{ __('Paid posting') }}</span>
                                <span class="g-setting__note" style="display:block">{{ __('Turn off to make posting free for everyone') }}</span>
                            </span>
                            <input type="hidden" name="marketing_paid" value="0">
                            <input type="checkbox" role="switch" class="g-switch" name="marketing_paid" value="1" @checked(old('marketing_paid', $values['marketing_paid']))>
                        </label>
                        <div class="g-grid g-grid--2" style="gap:10px">
                            <label class="g-field">{{ __('Marketing ad fee (EGP)') }}
                                <input class="g-input g-ltr" name="marketing_fee" type="number" min="0" step="1" value="{{ old('marketing_fee', $num($values['marketing_fee'])) }}">
                            </label>
                            <label class="g-field">{{ __('Offer publishing fee (EGP)') }}
                                <input class="g-input g-ltr" name="offer_publishing_fee" type="number" min="0" step="1" value="{{ old('offer_publishing_fee', $num($values['offer_publishing_fee'])) }}">
                            </label>
                        </div>
                        <p class="g-setting__note">{{ __('Prices by how many days it runs. Leave 0 to use the flat fee above.') }}</p>
                        <div class="g-grid g-grid--2" style="gap:10px">
                            @foreach ([1, 2, 3] as $days)
                                <label class="g-field">{{ __('Ad price per day — :days days (EGP)', ['days' => $days]) }}
                                    <input class="g-input g-ltr" name="marketing_ad_day_rate_{{ $days }}" type="number" min="0" step="1" value="{{ old('marketing_ad_day_rate_' . $days, $num($values['marketing_ad_day_rate_' . $days])) }}">
                                </label>
                                <label class="g-field">{{ __('Offers fee — :days days, total (EGP)', ['days' => $days]) }}
                                    <input class="g-input g-ltr" name="offer_day_rate_{{ $days }}" type="number" min="0" step="1" value="{{ old('offer_day_rate_' . $days, $num($values['offer_day_rate_' . $days])) }}">
                                </label>
                            @endforeach
                        </div>
                    </div>
                </section>

                <div class="g-notice g-notice--info">
                    @include('dashboard.partials.icon', ['name' => 'info'])
                    <span>{{ __('New rates apply to operations confirmed after you save. Past operations keep the rate they were charged at.') }}</span>
                </div>

                @if ($canSave)
                    <div style="display:flex;justify-content:flex-end">
                        <button type="submit" class="g-btn g-btn--primary">{{ __('Save changes') }}</button>
                    </div>
                @endif
            </div>
        </div>
    </form>
@endsection
