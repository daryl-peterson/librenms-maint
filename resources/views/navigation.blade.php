<nav aria-label="{{ __('Maintenance') }}">
    <strong>{{ __('Maintenance') }}</strong> »
    <a href="{{ route('plugin.page', ['plugin' => \DRP\Maint\PluginProvider::NAME]) }}">{{ __('Notices and to-dos') }}</a> |
    <a href="{{ route('plugin.settings', ['plugin' => \DRP\Maint\PluginProvider::NAME]) }}">{{ __('Database Settings') }}</a>
</nav>
