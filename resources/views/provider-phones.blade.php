@php($lines = preg_split('/\R/', trim($provider->phones ?? '') ?: ($fallback ?? '—')))
@foreach (($firstOnly ?? false) ? array_slice($lines, 0, 1) : $lines as $line)
    @php($uri = \DRP\Maint\ProviderPhone::uri(preg_replace('/^[^0-9+][^+]*? - (?=[+(\d])/', '', $line)))
    @if ($uri)
        <a class="maint-phone" href="{{ $uri }}">{{ $line }}</a>
    @else
        <span>{{ $line }}</span>
    @endif
    @unless ($loop->last)<br>@endunless
@endforeach
