<div class="col-xs-12 col-lg-6">
    <section class="panel panel-default">
        <div class="panel-heading">@include('maint::navigation', ['current' => 'plugin.settings'])</div>
        <div class="panel-body"><a class="btn btn-default" href="{{ route('maint.automation') }}">{{ __('Notifications and automation') }}</a></div>
        <div class="panel-body"><h2 class="h4">{{ __('Database settings') }}</h2></div>
        <div class="panel-body">@include('maint::database')</div>
    </section>
</div>
