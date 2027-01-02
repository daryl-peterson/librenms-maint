<!doctype html>
<html lang="{{ str_replace('_', '-', config('app.locale', 'en')) }}">
<head>
    <meta charset="utf-8">
    <meta http-equiv="Content-Security-Policy" content="default-src 'none'; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Emergency resource directory') }} · {{ $generated->toDateString() }}</title>
    <style>
        * { box-sizing:border-box }
        body { max-width:980px; margin:auto; padding:24px; font:16px/1.5 system-ui,sans-serif; color:#19334a; background:#f4f7fa; overflow-wrap:anywhere }
        header { border-top:5px solid #087d77 }
        h1,h2,h3,p { margin:10px 0 }
        small { color:#495e70 }
        nav { display:flex; gap:24px; margin:16px 0 }
        a { color:#006663 }
        .maint-phone { display:inline-block; padding:6px 0 }
        article { background:white; border:1px solid #ccd8e0; padding:16px; margin-bottom:16px; border-radius:8px }
        h3 { margin-top:0 }
        .contacts, .entry { display:grid; grid-template-columns:1fr 1fr; gap:10px; margin-top:10px }
        .entry { padding-top:10px; border-top:1px solid #ccd8e0; break-inside:avoid }
        .notes { grid-column:1/-1 }
        span { display:block; white-space:pre-wrap }
        @media(max-width:560px) { body {padding:12px} .contacts,.entry {grid-template-columns:1fr} }
        @media print { body {color:black;background:white;padding:0;font-size:10pt} nav, .screen {display:none} article {break-inside:avoid} h2,h3 {break-after:avoid} }
    </style>
</head>
<body id="top">
    <header>
        <h1>{{ __('Emergency resource directory') }}</h1>
        <strong>{{ __('Private copy') }}</strong> · {{ $generated->format('M j, Y H:i:s T') }} ({{ $generated->timezoneName }})
        <p class="screen">{{ __('Use Find to search by device, ID or provider. Print to save a PDF. Keep this copy secure and download a new one after changes.') }}</p>
        <nav>@foreach ($sections as $type => $section)<a href="#{{ $type }}">{{ $section['title'] }}</a>@endforeach</nav>
    </header>
    @foreach ($sections as $type => $section)
        <section id="{{ $type }}">
            <h2>{{ $section['title'] }}</h2>
            @forelse ($section['providers'] as $provider)
                <article>
                    <h3>{{ $provider->name }}</h3>
                    @if ($type === 'circuit' && $provider->asn)
                        <p><strong>{{ __('Provider ASN') }}</strong> · AS{{ $provider->asn }}</p>
                    @endif
                    @include('maint::sales-contact')
                    <div class="contacts">
                        <div><strong>{{ __('Phone numbers') }}</strong><span>@include('maint::provider-phones')</span></div>
                        <div><strong>{{ __('Website') }}</strong><span>{{ $provider->website ?: '—' }}</span></div>
                        @if (filled($provider->notes))
                            <div class="notes"><strong>{{ __('Provider notes') }}</strong><span>{{ $provider->notes }}</span></div>
                        @endif
                    </div>
                    @forelse ($section['assignments']->get($provider->id, []) as $record)
                        <div class="entry">
                            <div><strong>{{ $section['identifier'] }}</strong><span>{{ $record->reference }}</span></div>
                            <div><strong>{{ __('Device') }}</strong><span>{{ $record->device_id ? $section['devices']->get($record->device_id, __('Device unavailable')) : __('Unassigned') }}</span></div>
                            @if ($type === 'circuit')
                                @include('maint::circuit-capacity', ['circuit' => $record])
                                <div><strong>{{ __('Our interface IP') }}</strong><span>{{ $record->interface_ip ?: '—' }}</span></div>
                                <div><strong>{{ __('Gateway') }}</strong><span>{{ $record->gateway ?: '—' }}</span></div>
                            @endif
                            @include('maint::resource-details')
                            @if (filled($record->notes))
                                <div class="notes"><strong>{{ $type === 'power' ? __('Meter notes') : __('Circuit notes') }}</strong><span>{{ $record->notes }}</span></div>
                            @endif
                        </div>
                    @empty
                        <small>{{ __('No visible assignments') }}</small>
                    @endforelse
                </article>
            @empty
                <p>{{ __('No providers recorded.') }}</p>
            @endforelse
            <a class="screen" href="#top">{{ __('Back to top') }}</a>
        </section>
    @endforeach
</body>
</html>
