<ul class="maint-widget-cards">
    @forelse ($todos as $item)
        <li style="--priority:{{ \DRP\Maint\Planning::PRIORITY_COLORS[$item->priority] ?? '#526477' }}">
            <a class="record-link" href="{{ route('maint.items.todo', ['view' => $item->id]) }}">{{ filled($item->title) ? $item->title : __('To-Do').' #'.$item->id }}</a>
        </li>
    @empty
        <li style="--priority:#42835b;padding:8px 12px">{{ __('No open tasks') }}</li>
    @endforelse
</ul>
