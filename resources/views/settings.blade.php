<div class="col-xs-12 col-lg-6">
    <section class="panel panel-default">
        <div class="panel-heading">@include('maint::navigation', ['current' => 'plugin.settings'])</div>
        <div class="panel-body">@include('maint::branding')</div>
    </section>
    <section class="panel panel-default">
        <div class="panel-heading">{{ __('Database settings') }}</div>
        <div class="panel-body">@include('maint::database')</div>
    </section>
</div>
