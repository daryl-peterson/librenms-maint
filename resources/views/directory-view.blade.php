@extends('layouts.librenmsv1')
@section('title', $assignments ? $row->reference : $provider->name)
@section('content')
@include('maint::editor-styles')
<section class="panel panel-default maint-editor-panel" style="max-width:900px;overflow-wrap:anywhere">
    <div class="panel-heading">@include('maint::navigation', ['current' => $listRoute])</div>
    <div class="panel-body">
        <a class="btn btn-default btn-sm pull-right" href="{{ route($route, $filters) }}">
            <i class="fa fa-arrow-left" aria-hidden="true"></i> {{ __('Back to list') }}
        </a>
        @if ($assignments)
            @php($exportLabel = $power ? __('Export power meter') : __('Export circuit'))
            <a class="btn btn-default btn-sm" download href="{{ route('maint.resources.export', [($power ? 'meter' : 'circuit') => $row->id]) }}"
               title="{{ $exportLabel }}" aria-label="{{ $exportLabel }}">
                <i class="fa fa-download" aria-hidden="true"></i>
            </a>
        @endif
        <h1 class="h4">
            @if ($assignments)
                {{ $power ? __('Meter ID') : __('Circuit ID') }} · {{ $row->reference }}
            @else
                {{ $provider->name }}
            @endif
        </h1>
        @if ($assignments)
            <p><strong>{{ __('Device') }}</strong> ·
                @if ($device)
                    <a href="{{ route('device.overview', ['device' => $device->device_id]) }}">{{ $device->hostname }}</a>
                @else
                    {{ $row->device_id ? __('Device unavailable') : __('Unassigned') }}
                @endif
            </p>
            @include('maint::resource-details', ['record' => $row])
            @unless ($power)
                @include('maint::circuit-capacity', ['circuit' => $row])
                <p><strong>{{ __('Our interface IP') }}</strong> · {{ $row->interface_ip ?: '—' }}</p>
                <p><strong>{{ __('Gateway') }}</strong> · {{ $row->gateway ?: '—' }}</p>
            @endunless
            <h2 class="h5"><strong>{{ $power ? __('Meter notes') : __('Circuit notes') }}</strong></h2>
            <div style="white-space:pre-wrap">{{ $row->notes ?: __('No notes') }}</div>
            <hr>
            <h2 class="h4">{{ $power ? __('Power provider') : __('Circuit provider') }} · {{ $provider->name }}</h2>
        @endif
        @include('maint::sales-contact')
        @unless ($power)
            <p><strong>{{ __('Provider ASN') }}</strong> · {{ $provider->asn ? 'AS'.$provider->asn : '—' }}</p>
        @endunless
        <div class="row">
            <div class="col-sm-6">
                <strong>{{ __('Phone numbers') }}</strong>
                <p>@include('maint::provider-phones', ['fallback' => __('Not provided')])</p>
            </div>
            <div class="col-sm-6">
                <strong>{{ __('Website') }}</strong>
                <p>
                    @if ($provider->website)
                        <a href="{{ $provider->website }}" target="_blank" rel="noopener noreferrer">{{ $provider->website }} ↗</a>
                    @else
                        {{ __('Not provided') }}
                    @endif
                </p>
            </div>
        </div>
        <h2 class="h5"><strong>{{ __('Provider notes') }}</strong></h2>
        <div style="white-space:pre-wrap">{{ $provider->notes ?: __('No notes') }}</div>
    </div>
</section>
@endsection
