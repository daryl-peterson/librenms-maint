<div style="padding:10px 14px;text-align:left">
    @include('maint::items', ['manage' => false])
    <a href="{{ route('plugin.page', ['plugin' => \DRP\Maint\PluginProvider::NAME]) }}">{{ __('Manage maintenance') }}</a>
</div>
