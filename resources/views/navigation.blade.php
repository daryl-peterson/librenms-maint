<style>
    .panel:has(> .panel-heading > .maint-navigation) label {
        font-weight: 600;
    }
</style>
<nav class="maint-navigation tw:flex tw:justify-between" aria-label="{{ __('Maintenance') }}">
    <div class="tw:min-h-8 tw:p-2" style="display:flex;align-items:center;flex-wrap:wrap;gap:6px">
        <strong style="font-size:1.1em">{{ __('Maintenance') }}</strong> »
        @foreach (['plugin.page' => 'Plugin', 'maint.items.notice' => 'Notices', 'maint.items.todo' => 'To-Dos', 'maint.calendar' => 'Calendar', 'maint.items.history' => 'History'] as $name => $label)
            @unless ($loop->first)
                <span aria-hidden="true"> | </span>
            @endunless
            <span @class(['pagemenu-selected' => $current === $name])>
                <a href="{{ route($name, str_starts_with($name, 'plugin.') ? ['plugin' => \DRP\Maint\PluginProvider::NAME] : []) }}"
                   @if ($current === $name) aria-current="page" @endif>{{ __($label) }}</a>
            </span>
        @endforeach
        <span aria-hidden="true"> | </span>
        @php($more = [
            'maint.audit' => 'Audit',
            'maint.appearance' => 'Branding',
            'maint.automation' => 'Notifications',
            'maint.reports' => 'Reports',
            'plugin.settings' => 'Settings',
            'maint.subscribers' => 'Subscriptions',
            'maint.templates' => 'Templates',
        ])
        <div class="dropdown">
            <button type="button" class="btn btn-link btn-sm dropdown-toggle {{ isset($more[$current]) ? 'pagemenu-selected' : '' }}" data-toggle="dropdown" aria-expanded="false" aria-haspopup="true">
                {{ __($more[$current] ?? 'More') }} <span class="caret"></span>
            </button>
            <ul class="dropdown-menu dropdown-menu-right">
                @foreach ($more as $name => $label)
                    <li @class(['active' => $current === $name])>
                        <a href="{{ route($name, $name === 'plugin.settings' ? ['plugin' => \DRP\Maint\PluginProvider::NAME] : []) }}"
                           @if ($current === $name) aria-current="page" @endif>{{ __($label) }}</a>
                    </li>
                @endforeach
            </ul>
        </div>
    </div>
</nav>
@push('scripts')
<script>
$(function () {
    const panel = document.querySelector('.maint-navigation')?.closest('.panel');
    if (!panel) return;
    @if ($current === 'maint.items.notice')
        @include('maint::notice-time')
    @endif
    @include('maint::form-guard')
});
</script>
@endpush
