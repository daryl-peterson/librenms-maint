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
                        @php($selectedProvider = old('provider_id', $row->provider_id ?? $filters['provider'] ?? null))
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
                @else
                    <div class="form-group">
                        <label for="provider-name">{{ __('Provider name') }}</label>
                        <input id="provider-name" class="form-control" name="name" required maxlength="160" value="{{ old('name', $row->name ?? '') }}">
                    </div>
                    <div class="form-group">
                        <label for="provider-phones">{{ __('Phone numbers') }}</label>
                        <textarea id="provider-phones" class="form-control" rows="3" name="phones" maxlength="2000" placeholder="{{ __('Enter one per line, e.g. Support (555) 010-1234 ext. 2') }}">{{ old('phones', $row->phones ?? '') }}</textarea>
                    </div>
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
