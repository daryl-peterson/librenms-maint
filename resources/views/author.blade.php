<div class="panel-footer" style="display:flex;align-items:center;gap:12px;flex-wrap:wrap">
    <img src="{{ $author['homepage'] }}.png?size=112" width="56" height="56" class="img-circle"
         alt="" referrerpolicy="no-referrer">
    <div style="flex:1 1 210px">
        <strong>{{ __('Author') }}</strong> <a href="{{ $author['homepage'] }}">{{ $author['name'] }}</a>
        <span class="text-muted"> · v{{ $version }}</span><br>
        <a href="{{ $sourceUrl }}">{{ __('Source on GitHub') }}</a> ·
        <a href="{{ $sponsorUrl }}" target="_blank" rel="noopener noreferrer">{{ __('GitHub Sponsors') }}</a>
    </div>
    <a href="{{ $coffeeUrl }}" target="_blank" rel="noopener noreferrer">
        <img src="https://cdn.buymeacoffee.com/buttons/default-orange.png" width="174" height="41"
             alt="{{ __('Buy Me a Coffee') }}" referrerpolicy="no-referrer">
    </a>
</div>
