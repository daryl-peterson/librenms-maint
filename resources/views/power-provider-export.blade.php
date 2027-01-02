<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Power provider directory') }}</title>
    <style>
        body { margin: auto; max-width: 58rem; padding: 1.5rem; font: 16px/1.5 system-ui, sans-serif; color: #172e40; }
        header { border-top: 4px solid #00786e; }
        article { border: 1px solid #ccd8e1; border-radius: .5rem; padding: 1rem; margin-block: 1rem; overflow-wrap: anywhere; }
        h2 { margin: 0 0 .5rem; }
        .notes { white-space: pre-wrap; }
        a { color: #006c67; }
        @media print { article { break-inside: avoid; } }
    </style>
</head>
<body>
<header>
    <h1>{{ __('Power provider directory') }}</h1>
    <p>{{ __('Private copy') }} · {{ $generated->format('M j, Y H:i T') }}</p>
</header>
@forelse ($providers as $provider)
    <article>
        <h2>{{ $provider->name }}</h2>
        <strong>{{ __('Phone numbers') }}</strong>
        <div>@include('maint::provider-phones')</div>
        @include('maint::sales-contact')
        @if ($provider->website)<p><strong>{{ __('Website') }}</strong> {{ $provider->website }}</p>@endif
        @if ($provider->notes)<p class="notes">{{ $provider->notes }}</p>@endif
    </article>
@empty
    <p>{{ __('No power providers found.') }}</p>
@endforelse
</body>
</html>
