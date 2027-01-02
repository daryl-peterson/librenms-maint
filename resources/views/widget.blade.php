@include('maint::theme')
<style>
    .grid-stack-item[data-type="maint-{{ $kind === 'todo' ? 'todos' : 'notices' }}"] .dashboard-widget-title {
        font-size:18px; font-weight:700; line-height:1.1;
    }
    .maint-widget-cards { list-style:none; padding:0; margin:0 0 12px; display:grid; gap:10px }
    .maint-widget-cards li {
        border:1px solid rgba(125,140,155,.34); border-left:4px solid var(--priority,#337ab7);
        border-radius:6px; overflow-wrap:anywhere;
    }
    .maint-widget-cards .record-link { width:100%; padding:8px 12px; font-weight:600 }
    .maint-widget { container-type:inline-size; overflow-wrap:anywhere }
    .maint-widget .label { white-space:normal }
    .maint-widget .record-link { display:inline-flex; align-items:center; min-height:32px }
    @container (max-width:480px) {
        .maint-widget .record-link { min-height:44px }
    }
</style>
<div class="maint-widget" style="padding:10px 14px;text-align:left">
    @if ($kind === 'todo')
        @include('maint::todo-widget')
    @else
        <ul class="maint-widget-cards">
            @forelse ($notices as $item)
                <li>
                    <a class="record-link" href="{{ route('maint.progress.show', $item->id) }}">{{ filled($item->title) ? $item->title : __('Notice').' #'.$item->id }}</a>
                </li>
            @empty
                <li style="padding:8px 12px">{{ __('No active notices') }}</li>
            @endforelse
        </ul>
    @endif
    <a class="record-link" href="{{ route('maint.items.' . $kind) }}">{{ $kind === 'notice' ? __('Manage notices') : __('Manage To-Do List') }}</a>
</div>
