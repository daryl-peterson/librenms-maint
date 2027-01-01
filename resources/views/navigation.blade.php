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
        @php($menus = [
            'Resources' => [
                'maint.circuits' => 'Circuits',
                'maint.power' => 'Power',
            ],
            'Settings' => [
                'maint.audit' => 'Audit Log',
                'maint.appearance' => 'Branding',
                'plugin.settings' => 'Database',
                'maint.automation' => 'Notifications',
                'maint.reports' => 'Reports',
                'maint.subscribers' => 'Subscriptions',
                'maint.templates' => 'Templates',
            ],
        ])
        @foreach ($menus as $menu => $links)
            <span aria-hidden="true"> | </span>
            <div class="dropdown">
                <button type="button" class="btn btn-link btn-sm dropdown-toggle {{ isset($links[$current]) ? 'pagemenu-selected' : '' }}"
                        data-toggle="dropdown" aria-expanded="false" aria-haspopup="true"
                        @if ($menu === 'Settings') title="{{ __('Settings') }}" aria-label="{{ __('Settings') }}" @endif>
                    @if ($menu === 'Settings')
                        <i class="fa fa-cog fa-lg" aria-hidden="true"></i>
                    @else
                        {{ __($menu) }} <span class="caret"></span>
                    @endif
                </button>
                <ul class="dropdown-menu dropdown-menu-right">
                    @foreach ($links as $name => $label)
                        <li @class(['active' => $current === $name])>
                            <a href="{{ route($name, $name === 'plugin.settings' ? ['plugin' => \DRP\Maint\PluginProvider::NAME] : []) }}"
                               @if ($current === $name) aria-current="page" @endif>{{ __($label) }}</a>
                        </li>
                    @endforeach
                    @if ($menu === 'Resources')
                        <li class="divider" role="separator"></li>
                        <li><a href="{{ route('maint.resources.export') }}" download title="{{ __('Download all visible resources and private notes as an offline HTML file') }}">
                            <i class="fa fa-download" aria-hidden="true"></i> {{ __('Emergency export') }}
                        </a></li>
                    @endif
                </ul>
            </div>
        @endforeach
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
