<div class="panel-body" style="display:flex;align-items:flex-start;gap:15px;flex-wrap:wrap">
    <img src="{{ $author['homepage'] }}.png?size=150" width="75" height="75" class="img-circle"
         alt="" referrerpolicy="no-referrer">
    <div>
        <strong>{{ __('Author') }}</strong> : <a href="{{ $author['homepage'] }}">{{ $author['name'] }}</a><br>
        <strong>{{ __('Version') }}</strong> : v{{ $version }}<br>
        <strong>{{ __('Buy Me Coffee') }}</strong> :
        <a href="{{ $coffeeUrl }}" target="_blank" rel="noopener noreferrer" style="display:block;margin:6px 0">
            <img src="https://cdn.buymeacoffee.com/buttons/default-orange.png" width="174" height="41"
                 alt="{{ __('Buy Me a Coffee') }}" referrerpolicy="no-referrer">
        </a>
        <small>
            <a href="{{ $sourceUrl }}">{{ __('Source on GitHub') }}</a> ·
            <a href="{{ $sponsorUrl }}" target="_blank" rel="noopener noreferrer">{{ __('GitHub Sponsors') }}</a>
        </small>
    </div>
</div>
