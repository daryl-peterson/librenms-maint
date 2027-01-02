<style>
    .grid-stack-item[data-type="maint-todos"] .dashboard-widget-title {
        font-size:18px; font-weight:700; line-height:1.1;
    }
    .maint-todo-cards { list-style:none; padding:0; margin:0 0 12px; display:grid; gap:10px }
    .maint-todo-cards li {
        border:1px solid rgba(125,140,155,.34); border-left:4px solid var(--priority);
        border-radius:6px; padding:12px 14px; overflow-wrap:anywhere; line-height:1.45;
    }
    .maint-todo-cards .task-top, .maint-todo-cards .task-meta {
        display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:5px 12px;
    }
    .maint-todo-cards .task-top strong { font-size:16px; font-weight:700; min-width:0 }
    .maint-todo-cards .task-top small { font-size:12px; font-weight:400 }
    .maint-todo-cards .task-text { white-space:pre-wrap; margin:8px 0; font-size:14px }
    .maint-todo-cards .task-meta { font-size:12px; opacity:.85; margin-top:9px }
    .maint-todo-cards .task-meta i { margin-right:4px }
</style>
<ul class="maint-todo-cards">
    @forelse ($items->get('todo', collect())->sortByDesc('priority') as $item)
        <li style="--priority:{{ \DRP\Maint\Planning::PRIORITY_COLORS[$item->priority] ?? '#526477' }}">
            <div class="task-top">
                <strong>
                    @if ($item->device_id || isset($item->device_label))
                        @include('maint::device')
                    @else
                        {{ __('To-do') }} #{{ $item->id }}
                    @endif
                </strong>
                @include('maint::priority')
            </div>
            <div class="task-text"><a class="record-link" href="{{ route('maint.items.edit', $item->id) }}">{{ $item->message }}</a></div>
            @if ($item->parent_id)
                <div style="font-size:13px">
                    <i class="fa fa-calendar" aria-hidden="true"></i> {{ __('Maintenance') }}
                    @include('maint::todo-parent')
                </div>
            @endif
            <div class="task-meta">
                <span><i class="fa fa-user" aria-hidden="true"></i> {{ $item->technician_id ? $technicians->get($item->technician_id, __('Unavailable')) : __('Unassigned') }}</span>
                <span><i class="fa fa-clock-o" aria-hidden="true"></i> {{ $item->created_at }}</span>
            </div>
        </li>
    @empty
        <li style="--priority:#42835b">{{ __('No open tasks') }}</li>
    @endforelse
</ul>
