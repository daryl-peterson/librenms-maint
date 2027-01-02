@extends('layouts.librenmsv1')
@section('title', $assignments ? ($power ? __('Power meter') : __('Circuit')) : ($power ? __('Power provider') : __('Circuit provider')))
@section('content')
@include('maint::editor-styles')
<section class="panel panel-default maint-editor-panel" style="max-width:900px">
    <div class="panel-heading">@include('maint::navigation', ['current' => $listRoute])</div>
    <div class="panel-body">
        <h1 class="h4">{{ $assignments ? ($row ? ($power ? __('Edit power meter') : __('Edit circuit')) : ($power ? __('Add power meter') : __('Add circuit'))) : ($row ? ($power ? __('Edit power provider') : __('Edit circuit provider')) : ($power ? __('Add power provider') : __('Add circuit provider'))) }}</h1>
        @if (isset($errors) && $errors->any())<p class="alert alert-danger">{{ $errors->first() }}</p>@endif
        @if ($assignments && $providers->isEmpty())
            <a href="{{ route($providerRoute, ['add' => 1]) }}">{{ ($power ? __('Add a power provider before creating your first meter.') : __('Add a provider before creating your first circuit.')) }}</a>
        @else
            <form method="post" action="{{ route($route) }}">
                @csrf
                @if ($row)
                    <input type="hidden" name="id" value="{{ $row->id }}">
                    <input type="hidden" name="revision" value="{{ old('revision', \DRP\Maint\Workflow::revision($row)) }}">
                @endif
                @if ($assignments)
                    <div class="form-group">
                        <label for="reference">{{ ($power ? __('Meter ID') : __('Circuit ID')) }}</label>
                        <input class="form-control" id="reference" name="reference" required maxlength="160" value="{{ old('reference', $row->reference ?? '') }}" placeholder="{{ ($power ? __('Meter number supplied by the power provider') : __('Circuit identifier supplied by the provider')) }}">
                    </div>
                    <div class="form-group">
                        <label for="provider">{{ ($power ? __('Power provider') : __('Circuit provider')) }}</label>
                        @php $selectedProvider = old('provider_id', $row->provider_id ?? $filters['provider'] ?? null); @endphp
                        <select id="provider" name="provider_id" class="form-control" required>
                            <option value="">{{ __('Select provider') }}</option>
                            @foreach ($providers as $provider)
                                <option value="{{ $provider->id }}" @selected($selectedProvider == $provider->id)>{{ $provider->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div aria-live="polite">
                        @foreach ($providers as $provider)
                            <div class="well well-sm" data-provider="{{ $provider->id }}" @if ($selectedProvider != $provider->id) hidden @endif style="overflow-wrap:anywhere">
                                @if (!$power && $provider->asn)
                                    <p><strong>{{ __('Provider ASN') }}</strong> · AS{{ $provider->asn }}</p>
                                @endif
                                @include('maint::sales-contact')
                                <strong>{{ __('Phone numbers') }}</strong>
                                <p>@include('maint::provider-phones')</p>
                                <strong>{{ __('Provider website') }}</strong>
                                @if ($provider->website)
                                    <a href="{{ $provider->website }}" target="_blank" rel="noopener noreferrer">{{ $provider->website }} ↗</a>
                                @else
                                    <span class="text-muted">{{ __('Not provided') }}</span>
                                @endif
                                <div style="margin-top:8px"><strong>{{ __('Provider notes') }}</strong></div>
                                <div style="white-space:pre-wrap">{{ $provider->notes ?: __('No provider notes') }}</div>
                            </div>
                        @endforeach
                    </div>
                    <div class="form-group">
                        <label for="directory-device">{{ __('Assigned device (optional)') }}</label>
                        <select id="directory-device" name="device_id" class="form-control">
                            <option value=""></option>
                            @if ($device)<option value="{{ $device->device_id }}" selected>{{ $device->hostname }}</option>@endif
                        </select>
                    </div>
                    @if ($power)
                        <div class="form-group">
                            <label for="power-location">{{ __('Location (optional)') }}</label>
                            <select id="power-location" name="location_id" class="form-control">
                                <option value="">{{ __('Unassigned') }}</option>
                                @foreach ($locations as $id => $name)
                                    <option value="{{ $id }}" @selected((string) old('location_id', $row->location_id ?? $filters['location'] ?? '') === (string) $id)>{{ $name }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                    @include('maint::resource-fields')
                    @unless ($power)
                        <div class="row">
                            @php
                                $ports = [100, 1000, 2500, 5000, 10000, 25000, 40000, 50000, 100000, 200000, 400000];
                                $rates = [
                                    'link_speed_mbps' => [__('Physical link speed'), __('Maximum speed of the port.'), $ports],
                                    'purchased_mbps' => [__('Purchased bandwidth'), __('Service rate on your provider contract.'),
                                        [1, 5, 10, 20, 25, 50, 75, 100, 150, 200, 250, 300, 400, 500, 600, 750, 800, 1000, 2000, 2500, 5000, 10000, 20000, 25000, 40000, 50000, 100000, 200000, 400000]],
                                ];
                            @endphp
                            @foreach ($rates as $field => [$label, $help, $options])
                                @php
                                    $value = old($field, $row->$field ?? '');
                                    $custom = filled($value) && !in_array((string) $value, array_map('strval', $options), true);
                                @endphp
                                <div class="form-group col-sm-6">
                                    <label for="{{ $field }}">{{ $label }}</label>
                                    <select class="form-control" id="{{ $field }}" data-rate="{{ $field }}" @unless($custom) name="{{ $field }}" @endunless aria-describedby="{{ $field }}-help">
                                        <option value="">{{ __('Not specified') }}</option>
                                        @foreach ($options as $speed)
                                            <option value="{{ $speed }}" @selected((string) $value === (string) $speed)>{{ $speed >= 1000 ? ($speed / 1000).' Gbps' : $speed.' Mbps' }}</option>
                                        @endforeach
                                        <option value="custom" @selected($custom)>{{ __('Custom (Mbps)') }}</option>
                                    </select>
                                    <div id="{{ $field }}-custom" @unless($custom) hidden @endunless>
                                        <label for="{{ $field }}-input">{{ $label }} (Mbps)</label>
                                        <input class="form-control" type="number" id="{{ $field }}-input" name="{{ $field }}"
                                               min="{{ $options[0] }}" max="400000" value="{{ $custom ? $value : '' }}" required @disabled(!$custom)>
                                    </div>
                                    <small class="help-block" id="{{ $field }}-help">{{ $help }}</small>
                                </div>
                            @endforeach
                        </div>
                        <div class="row">
                            <div class="form-group col-sm-6">
                                <label for="interface-ip">{{ __('Our interface IP (optional)') }}</label>
                                <input class="form-control" id="interface-ip" name="interface_ip" maxlength="49" value="{{ old('interface_ip', $row->interface_ip ?? '') }}" placeholder="192.0.2.2/30" aria-describedby="interface-help">
                                <small class="help-block" id="interface-help">{{ __('IPv4 or IPv6, with or without a prefix length.') }}</small>
                            </div>
                            <div class="form-group col-sm-6">
                                <label for="gateway">{{ __('Gateway (optional)') }}</label>
                                <input class="form-control" id="gateway" name="gateway" maxlength="45" value="{{ old('gateway', $row->gateway ?? '') }}" placeholder="192.0.2.1">
                            </div>
                        </div>
                    @endunless
                @else
                    <div class="form-group">
                        <label for="provider-name">{{ __('Provider name') }}</label>
                        <input id="provider-name" class="form-control" name="name" required maxlength="160" value="{{ old('name', $row->name ?? '') }}">
                    </div>
                    @unless ($power)
                        <div class="form-group">
                            <label for="provider-asn">{{ __('Autonomous system number (ASN, optional)') }}</label>
                            <input class="form-control" type="number" inputmode="numeric" id="provider-asn" name="asn" min="1" max="4294967294" value="{{ old('asn', $row->asn ?? '') }}" placeholder="64512">
                        </div>
                    @endunless
                    <fieldset>
                        <legend class="h5">{{ __('Sales representative (optional)') }}</legend>
                        <div class="form-group">
                            <label for="sales-name">{{ __('Sales rep name') }}</label>
                            <input class="form-control" id="sales-name" name="sales_name" maxlength="160" value="{{ old('sales_name', $row->sales_name ?? '') }}">
                        </div>
                        <div class="row">
                            <div class="form-group col-sm-6">
                                <label for="sales-phone">{{ __('Sales phone') }}</label>
                                <input class="form-control" type="tel" id="sales-phone" name="sales_phone" maxlength="100" value="{{ old('sales_phone', $row->sales_phone ?? '') }}">
                            </div>
                            <div class="form-group col-sm-6">
                                <label for="sales-email">{{ __('Sales email') }}</label>
                                <input class="form-control" type="email" id="sales-email" name="sales_email" maxlength="254" value="{{ old('sales_email', $row->sales_email ?? '') }}">
                            </div>
                        </div>
                    </fieldset>
                    @include('maint::provider-phone-fields')
                    <div class="form-group">
                        <label for="provider-website">{{ __('Website or support portal') }}</label>
                        <input id="provider-website" class="form-control" type="url" name="website" maxlength="2048" placeholder="https://example.com/support" value="{{ old('website', $row->website ?? '') }}">
                    </div>
                @endif
                <div class="form-group">
                    <label for="directory-notes">{{ $assignments ? ($power ? __('Meter notes') : __('Circuit notes')) : __('Provider notes') }}</label>
                    <textarea id="directory-notes" class="form-control" rows="5" maxlength="8000" name="notes" placeholder="{{ $assignments ? ($power ? __('Meter location, service panel or outage instructions') : __('Bandwidth, handoff, location or troubleshooting details')) : __('Support hours, escalation instructions or account references') }}">{{ old('notes', $row->notes ?? '') }}</textarea>
                    <p class="help-block">{{ __('For maintenance administrators only. Do not store passwords here.') }}</p>
                </div>
                <div class="maint-actions">
                    <button class="btn btn-primary" name="action" value="save"><i class="fa fa-save" aria-hidden="true"></i> {{ __('Save') }}</button>
                    <a class="btn btn-default" href="{{ route($route) }}">{{ __('Cancel') }}</a>
                </div>
            </form>
            @if ($row)
                <hr>
                <details>
                    <summary class="text-danger">{{ $assignments ? ($power ? __('Delete power meter') : __('Delete circuit')) : ($power ? __('Delete power provider') : __('Delete circuit provider')) }}</summary>
                    <form method="post" action="{{ route($route) }}">
                        @csrf
                        <input type="hidden" name="id" value="{{ $row->id }}">
                        <input type="hidden" name="revision" value="{{ \DRP\Maint\Workflow::revision($row) }}">
                        <label><input type="checkbox" name="confirm" value="1" required> {{ __('Permanently delete this record') }} · {{ $row->reference ?? $row->name }}</label>
                        <button name="action" value="delete" class="btn btn-danger btn-sm">{{ __('Delete') }}</button>
                    </form>
                </details>
            @endif
        @endif
    </div>
</section>
@if ($assignments && $providers->isNotEmpty())
    @push('scripts')
    <script>
        $(function () {
            const provider = document.getElementById('provider');
            provider.form.querySelectorAll('select[data-rate]').forEach(select => {
                const group = document.getElementById(select.dataset.rate + '-custom');
                const input = group.querySelector('input');
                function syncRate() {
                    const custom = select.value === 'custom';
                    group.hidden = input.disabled = !custom;
                    if (custom) select.removeAttribute('name');
                    else select.name = input.name;
                }
                select.addEventListener('change', syncRate);
                syncRate();
            });
            function showProvider() {
                provider.form.querySelectorAll('[data-provider]').forEach(panel => {
                    panel.hidden = panel.dataset.provider !== provider.value;
                });
            }
            provider.addEventListener('change', showProvider);
            showProvider();
            init_select2('#directory-device', 'device', {}, null, @js(__('Search devices')), {width: '100%', allowClear: true});
        });
    </script>
    @endpush
@endif
@endsection
