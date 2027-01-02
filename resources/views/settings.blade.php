@include('maint::settings-styles')
<div class="col-xs-12 col-lg-6">
    <section class="panel panel-default maint-settings">
        <div class="panel-heading">@include('maint::navigation', ['current' => 'plugin.settings'])</div>
        <div class="panel-body">
            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
                <strong>{{ __('Maintenance') }} v{{ \DRP\Maint\PluginProvider::VERSION }}</strong>
                <span class="label {{ $databaseStatus === \DRP\Maint\MaintenanceDatabase::Ready ? 'label-success' : 'label-warning' }}">{{ __($databaseStatus->value) }}</span>
            </div>
            <h2 class="h4">{{ __('Database settings') }}</h2>
            @include('maint::database')
        </div>
    </section>
</div>
