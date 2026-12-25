<nav class="tw:flex tw:justify-between" aria-label="{{ __('Maintenance') }}">
    <div class="tw:min-h-8 tw:p-2">
        <strong style="font-size:1.1em">{{ __('Maintenance') }}</strong> »
        @foreach (['plugin.page' => 'Plugin', 'plugin.settings' => 'Settings'] as $name => $label)
            @unless ($loop->first)
                <span aria-hidden="true"> | </span>
            @endunless
            <span @class(['pagemenu-selected' => $current === $name])>
                <a href="{{ route($name, ['plugin' => \DRP\Maint\PluginProvider::NAME]) }}"
                   @if ($current === $name) aria-current="page" @endif>{{ __($label) }}</a>
            </span>
        @endforeach
    </div>
</nav>
