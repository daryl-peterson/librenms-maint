@include('maint::theme')
<style>
    .maint-widget { container-type:inline-size; overflow-wrap:anywhere }
    .maint-widget .label { white-space:normal }
    .maint-widget .record-link { display:inline-flex; align-items:center; min-height:32px }
    @container (max-width:480px) {
        .maint-widget .record-link { min-height:44px }
        .maint-widget .list-group-item, .maint-widget .maint-todo-cards li { padding:8px }
        .maint-widget .task-meta { flex-direction:column; align-items:flex-start }
    }
</style>
<div class="maint-widget" style="padding:10px 14px;text-align:left">
    @if ($kind === 'todo')
        @include('maint::todo-widget')
    @else
        @include('maint::items', ['manage' => false])
    @endif
    <a class="record-link" href="{{ route('maint.items.' . $kind) }}">{{ $kind === 'notice' ? __('Manage notices') : __('Manage To-Do List') }}</a>
</div>
