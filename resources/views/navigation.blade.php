<nav aria-label="{{ __('Maintenance') }}">
    <strong>{{ __('Maintenance') }}</strong> »
    <a href="{{ route('plugin.page', ['plugin' => 'maint']) }}">{{ __('Notices and to-dos') }}</a> |
    <a href="{{ route('plugin.settings', ['plugin' => 'maint']) }}">{{ __('Database Settings') }}</a>
</nav>
