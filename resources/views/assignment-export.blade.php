<!doctype html>
<html lang="{{ str_replace('_', '-', config('app.locale', 'en')) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta http-equiv="Content-Security-Policy" content="default-src 'none'; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'">
    <title>{{ $power ? __('Power meter report') : __('Circuit report') }} · {{ $generated->toDateString() }}</title>
    <style>
        * { box-sizing:border-box }
        body { margin:auto; max-width:960px; padding:24px; background:#edf2f6; color:#18334a; font:15px/1.5 system-ui,sans-serif; overflow-wrap:anywhere }
        aside,header,footer { display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:6px 18px }
        aside { margin-bottom:16px; color:#445d72 }
        article { background:white; border:1px solid #ccd9e1; border-top:5px solid #00786e; border-radius:12px; margin-bottom:22px; padding:clamp(16px,4vw,36px); box-shadow:0 5px 16px #16354b0a }
        header,footer,h2 { font-size:12px; font-weight:700; text-transform:uppercase; letter-spacing:.08em; color:#006d65 }
        header span { padding:3px 10px; border:1px solid #cad7e0; border-radius:20px; color:#405768 }
        h1 { font-size:clamp(24px,4vw,34px); line-height:1.2; margin:18px 0 6px; letter-spacing:-.025em }
        h2 { margin:22px 0 10px; padding-bottom:6px; border-bottom:1px solid #d7e2e8; break-after:avoid }
        p { margin:0 }
        .grid { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:14px 24px }
        .rates { background:#eff8f7; border-left:3px solid #008479; margin:20px 0 0; padding:14px 16px; font-size:22px; font-weight:700 }
        .rates strong,dt,.caption { display:block; color:#476175; font-size:13px; font-weight:600 }
        dl { margin:0 }
        dd { margin:2px 0 0 }
        code { font-size:1em }
        a { color:#006c67; text-underline-offset:3px }
        .maint-phone { display:inline-block; padding:3px 0 }
        .notes { white-space:pre-wrap; margin-top:4px }
        footer { margin-top:26px; padding-top:12px; border-top:1px solid #d7e2e8; color:#486072; font-size:11px; letter-spacing:.03em }
        @media screen and (max-width:580px) { body {padding:10px} .grid {grid-template-columns:1fr} }
        @page { margin:15mm }
        @media print {
            body { background:white; padding:0; font-size:10pt }
            aside { display:none }
            article { box-shadow:none; border:0; border-top:4px solid #00786e; padding:12px 0; margin:0; border-radius:0 }
            article + article { break-before:page }
            dl > div,.rates,footer { break-inside:avoid }
            h1 {font-size:22pt}
        }
        @if ($pdf ?? false)
            body { padding:0; background:white; font:9.5pt/1.3 "DejaVu Sans", sans-serif; word-wrap:break-word }
            aside { display:none }
            article { border:0; border-top:4pt solid #00786e; border-radius:0; padding:10pt 0; margin:0 }
            header,footer { display:block; font-size:8pt }
            header span { float:right }
            h1 { font-size:24pt; line-height:1.2; margin:12pt 0 4pt }
            h2 { font-size:9pt; margin:9pt 0 4pt; page-break-after:avoid }
            .grid { display:block }
            .rates { display:table; width:100%; padding:8pt 12pt; margin:12pt 0; font-size:15pt }
            .rates > div { display:table-cell; width:50% }
            dl.grid > div,.report-details > div,.provider-details > div { display:inline-block; vertical-align:top; width:48%; margin-bottom:3pt }
            .report-details > div strong { display:block; color:#476175; font-size:8.5pt }
            .report-details { margin-top:8pt }
            code { font-family:"DejaVu Sans Mono",monospace; letter-spacing:normal }
            .grid:not(.rates) > div { margin-bottom:6pt }
            .rates strong,dt,.caption { font-size:9pt }
            .maint-phone { padding:0 }
            .notes { white-space:pre-wrap; word-wrap:break-word }
            footer { padding-top:5pt; margin-top:7pt }
        @endif
    </style>
</head>
<body>
    <aside><strong>{{ $power ? __('Power meters') : __('Circuits') }} · {{ $rows->count() }}</strong>{{ __('Private copy · Use Print to save as PDF') }}</aside>
    @forelse ($rows as $record)
        @php($provider = $providers->get($record->provider_id))
        <article>
            <header>{{ $power ? __('Power meter report') : __('Circuit report') }} <span>{{ __('Private copy') }}</span></header>
            @if ($power)
                <h1>{{ $provider->name }}</h1>
                <div class="grid rates">
                    <div><strong>{{ __('Meter ID') }}</strong>{{ $record->reference }}</div>
                    <div><strong>{{ __('Assigned device') }}</strong>{{ $record->device_id ? $devices->get($record->device_id, __('Device unavailable')) : __('Unassigned') }}</div>
                </div>
            @else
                <h1>{{ $record->reference }}</h1>
                <p>{{ $provider->name }}</p>
                <div class="grid rates">@include('maint::circuit-capacity', ['circuit' => $record])</div>
                <h2>{{ __('Network') }}</h2>
                <dl class="grid">
                    <div><dt>{{ __('Assigned device') }}</dt><dd>{{ $record->device_id ? $devices->get($record->device_id, __('Device unavailable')) : __('Unassigned') }}</dd></div>
                    <div><dt>{{ __('Provider ASN') }}</dt><dd>{{ $provider->asn ? 'AS'.$provider->asn : '—' }}</dd></div>
                    <div><dt>{{ __('Our interface IP') }}</dt><dd><code>{{ $record->interface_ip ?: '—' }}</code></dd></div>
                    <div><dt>{{ __('Gateway') }}</dt><dd><code>{{ $record->gateway ?: '—' }}</code></dd></div>
                </dl>
            @endif
            <div class="report-details">@include('maint::resource-details')</div>
            <h2>{{ __('Provider contacts') }}</h2>
            <div class="grid provider-details">
                <div><strong class="caption">{{ __('Phone numbers') }}</strong>@include('maint::provider-phones')</div>
                <div><strong class="caption">{{ __('Website') }}</strong>{{ $provider->website ?: '—' }}
                    @if ($pdf ?? false) @include('maint::sales-contact') @endif
                </div>
            </div>
            @unless ($pdf ?? false) @include('maint::sales-contact') @endunless
            <h2>{{ __('Notes') }}</h2>
            <div class="grid">
                <div><strong class="caption">{{ $power ? __('Meter notes') : __('Circuit notes') }}</strong><p class="notes">{{ $record->notes ?: '—' }}</p></div>
                <div><strong class="caption">{{ __('Provider notes') }}</strong><p class="notes">{{ $provider->notes ?: '—' }}</p></div>
            </div>
            <footer><span>{{ $generated->format('M j, Y H:i') }} · {{ $generated->timezoneName }}</span>@unless ($pdf ?? false)<span>{{ $loop->iteration }} / {{ $rows->count() }}</span>@endunless</footer>
        </article>
    @empty
        <p>{{ $power ? __('No visible power meters.') : __('No visible circuits.') }}</p>
    @endforelse
</body>
</html>
