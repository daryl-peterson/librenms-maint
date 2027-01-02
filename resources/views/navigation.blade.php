@include('maint::theme')
<style>
    .panel:has(> .panel-heading > .maint-navigation) label {
        font-weight: 600;
    }
    .maint-navigation .dropdown-toggle {
        font-size: inherit;
        padding: 3px 6px;
    }
    .maint-navigation { container-type: inline-size; }
    .maint-desktop-nav { display:flex; align-items:center; flex-wrap:wrap; gap:6px; }
    .maint-mobile-nav { display:none; width:100%; }
    @media screen and (max-width:991px) {
        .maint-desktop-nav { display:none; }
        .maint-mobile-nav { display:block; }
    }
    @container (max-width:650px) {
        .maint-desktop-nav { display:none; }
        .maint-mobile-nav { display:block; }
    }
    .maint-mobile-nav summary {
        display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap;
        gap:4px; min-height:44px; cursor:pointer; list-style:none;
    }
    .maint-mobile-nav summary::-webkit-details-marker { display:none; }
    .maint-mobile-nav summary span { font-weight:600; color:#337ab7; }
    .maint-mobile-nav summary i { margin-left:5px; }
    .maint-mobile-nav[open] > summary .fa-chevron-down, .maint-mobile-group[open] > summary .fa-chevron-down { transform:rotate(180deg); }
    .maint-mobile-group { border:1px solid #8886; border-radius:5px; margin-top:8px; padding:0 8px; }
    .maint-mobile-group summary { padding-right:6px; }
    .maint-mobile-grid > a:last-child:nth-child(odd) { grid-column:1/-1; }
    .maint-mobile-grid {
        display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:5px; margin:5px 0;
    }
    .maint-mobile-nav a {
        display:flex; align-items:center; padding:6px 10px; min-height:44px;
        border:1px solid #ccc; border-radius:4px; overflow-wrap:anywhere;
    }
    .maint-mobile-nav a[aria-current] { background:#337ab7; border-color:#337ab7; color:white; }
</style>
<nav class="maint-navigation tw:flex tw:justify-between" aria-label="{{ __('Maintenance') }}">
    <div class="maint-desktop-nav tw:min-h-8 tw:p-2">
        <strong style="font-size:1.1em">{{ __('Maintenance') }}</strong> »
        @php($menus = [
            'plugin.page' => 'Plugin',
            'Notices' => [
                'maint.items.notice' => 'Notices',
                'maint.items.todo' => 'To-Do',
            ],
            'maint.calendar' => 'Calendar',
            'maint.items.history' => 'History',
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
        @php($mobileLinks = [])
        @foreach ($menus as $menu => $links)
            @php($mobileLinks += is_string($links) ? [$menu => $links] : $links)
            @unless ($loop->first)
                <span aria-hidden="true"> | </span>
            @endunless
            @if (is_string($links))
                <span @class(['pagemenu-selected' => $current === $menu])>
                    <a href="{{ route($menu, $menu === 'plugin.page' ? ['plugin' => \DRP\Maint\PluginProvider::NAME] : []) }}"
                       @if ($current === $menu) aria-current="page" @endif>{{ __($links) }}</a>
                </span>
                @continue
            @endif
            <div class="dropdown">
                <button type="button" class="btn btn-link dropdown-toggle {{ isset($links[$current]) ? 'pagemenu-selected' : '' }}"
                        data-toggle="dropdown" aria-expanded="false" aria-haspopup="true"
                        @if ($menu === 'Settings') title="{{ __('Settings') }}" aria-label="{{ __('Settings') }}" @endif>
                    @if ($menu === 'Settings')
                        <i class="fa fa-cog fa-lg" aria-hidden="true"></i>
                    @else
                        {{ __($menu) }} <span class="caret"></span>
                    @endif
                </button>
                <ul @class(['dropdown-menu', 'dropdown-menu-right' => $menu !== 'Notices'])>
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
    <details class="maint-mobile-nav">
        <summary>
            <strong>{{ __('Maintenance') }}</strong>
            <span>{{ __($mobileLinks[$current] ?? 'Menu') }} <i class="fa fa-chevron-down" aria-hidden="true"></i></span>
        </summary>
        @php($groups = [
            'Resources' => $menus['Resources'] + ['maint.resources.export' => 'Emergency export'],
            'Settings' => $menus['Settings'],
        ])
        <div class="maint-mobile-grid">
            @foreach (array_diff_key($mobileLinks, ...array_values($groups)) as $name => $label)
                <a href="{{ route($name, $name === 'plugin.page' ? ['plugin' => \DRP\Maint\PluginProvider::NAME] : []) }}"
                   @if ($current === $name) aria-current="page" @endif>{{ __($label) }}</a>
            @endforeach
        </div>
        @foreach ($groups as $group => $links)
            <details class="maint-mobile-group" @if (isset($links[$current])) open @endif>
                <summary>
                    <strong><i class="fa {{ $group === 'Settings' ? 'fa-cog' : 'fa-folder-open' }}" aria-hidden="true"></i> {{ __($group) }}</strong>
                    <i class="fa fa-chevron-down" aria-hidden="true"></i>
                </summary>
                <div class="maint-mobile-grid">
                    @foreach ($links as $name => $label)
                        <a href="{{ route($name, $name === 'plugin.settings' ? ['plugin' => \DRP\Maint\PluginProvider::NAME] : []) }}"
                           @if ($name === 'maint.resources.export') download @endif
                           @if ($current === $name) aria-current="page" @endif>{{ __($label) }}</a>
                    @endforeach
                </div>
            </details>
        @endforeach
    </details>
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
