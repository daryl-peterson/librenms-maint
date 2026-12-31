<ul class="list-group">
    @forelse ($items->get($kind, []) as $item)
        <li class="list-group-item" id="{{ $kind }}-{{ $item->id }}">
            @include('maint::item-details')
        </li>
    @empty
        <li class="list-group-item text-muted">{{ $kind === 'notice' ? __('No active notices') : __('No open to-dos') }}</li>
    @endforelse
</ul>
