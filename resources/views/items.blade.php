<ul class="list-group">
    @forelse ($items->get($kind, []) as $item)
        <li class="list-group-item">
            @include('maint::device')
            <p style="white-space:pre-wrap;overflow-wrap:anywhere">{{ $item->message }}</p>
            @if ($kind === 'notice')
                @include('maint::window')
            @endif
            @if ($manage)
                <form method="post" action="{{ route('maint.items.complete', $item->id) }}">
                    @csrf
                    <small class="text-muted">{{ $item->created_at }}</small>
                    @if ($kind === 'notice')
                        <span class="label {{ $item->published ? 'label-success' : 'label-default' }}">{{ $item->published ? __('Public') : __('Internal') }}</span>
                        <a class="btn btn-primary btn-xs" href="{{ route('maint.progress.show', $item->id) }}">{{ __('Progress') }}</a>
                    @endif
                    <a class="btn btn-default btn-xs" href="{{ route('maint.items.edit', $item->id) }}">{{ __('Edit') }}</a>
                    <button class="btn btn-default btn-xs" type="submit">{{ $kind === 'notice' ? __('Close notice') : __('Mark complete') }}</button>
                    <a class="btn btn-danger btn-xs" href="{{ route('maint.items.confirm-delete', $item->id) }}">{{ __('Delete') }}</a>
                </form>
            @else
                <small class="text-muted">{{ $item->created_at }}</small>
            @endif
            @if ($kind === 'notice' && $item->reminder)
                <div class="alert alert-warning" style="margin:8px 0 0">
                    <strong>{{ __('Reminder') }}</strong> {{ $item->reminder }}
                    <a class="alert-link" href="{{ route('alert-schedule.index') }}">{{ __('Open scheduled maintenance') }}</a>
                </div>
            @endif
        </li>
    @empty
        <li class="list-group-item text-muted">{{ $kind === 'notice' ? __('No active notices') : __('No open to-dos') }}</li>
    @endforelse
</ul>
