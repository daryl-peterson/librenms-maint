<div style="padding:10px 14px;text-align:left">
    @include('maint::items', ['manage' => false])
    <a href="{{ route('maint.items.' . $kind) }}">{{ $kind === 'notice' ? __('Manage notices') : __('Manage to-dos') }}</a>
</div>
