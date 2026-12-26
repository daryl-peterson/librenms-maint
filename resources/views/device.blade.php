@if ($item->device_id)
    @if ($devices->has($item->device_id))
        <a href="{{ route('device.overview', ['device' => $item->device_id]) }}">{{ $devices->get($item->device_id) }}</a>
    @else
        <small class="text-muted">{{ __('Device unavailable') }}</small>
    @endif
@endif
