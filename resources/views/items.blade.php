<ul class="list-group">
    @forelse ($items->get($kind, []) as $item)
        <li class="list-group-item">
            @if ($item->device_id)
                @if ($devices->has($item->device_id))
                    <a href="{{ route('device.overview', ['device' => $item->device_id]) }}">{{ $devices->get($item->device_id) }}</a>
                @else
                    <small class="text-muted">{{ __('Device unavailable') }}</small>
                @endif
            @endif
            <p style="white-space:pre-wrap;overflow-wrap:anywhere">{{ $item->message }}</p>
            @if ($manage)
                <form method="post" action="{{ route('maint.items.complete', $item->id) }}">
                    @csrf
                    <small class="text-muted">{{ $item->created_at }}</small>
                    <button class="btn btn-default btn-xs" type="submit">{{ $kind === 'notice' ? __('Close notice') : __('Mark complete') }}</button>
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
