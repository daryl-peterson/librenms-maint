<div style="padding:10px 14px;text-align:left">
    @if ($kind === 'todo')
        @include('maint::todo-widget')
    @else
        @include('maint::items', ['manage' => false])
    @endif
    <a href="{{ route('maint.items.' . $kind) }}">{{ $kind === 'notice' ? __('Manage notices') : __('Manage to-dos') }}</a>
</div>
