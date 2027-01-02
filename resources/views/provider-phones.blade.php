@foreach (preg_split('/\R/', $provider->phones ?: ($fallback ?? '—')) as $line)
    @php($uri = \DRP\Maint\ProviderPhone::uri($line))
    @if ($uri)
        <a class="maint-phone" href="{{ $uri }}">{{ $line }}</a>
    @else
        <span>{{ $line }}</span>
    @endif
    @unless ($loop->last)<br>@endunless
@endforeach
