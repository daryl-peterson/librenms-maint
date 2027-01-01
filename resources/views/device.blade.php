@if ($item->device_id)
    @if ($devices->has($item->device_id))
        <a href="{{ route('device.overview', ['device' => $item->device_id]) }}">{{ $devices->get($item->device_id) }}</a>
        @if ($withCircuits ?? false)
            <a class="btn btn-default btn-xs" href="{{ route('maint.circuits', ['device' => $item->device_id]) }}"
               title="{{ __('Device circuits') }}" aria-label="{{ __('Device circuits') }}">
                <i class="fa fa-link" aria-hidden="true"></i>
            </a>
            <a class="btn btn-default btn-xs" href="{{ route('maint.power', ['device' => $item->device_id]) }}"
               title="{{ __('Device power meters') }}" aria-label="{{ __('Device power meters') }}">
                <i class="fa fa-bolt" aria-hidden="true"></i>
            </a>
        @endif
    @else
        <small class="text-muted">{{ __('Device unavailable') }}</small>
    @endif
@elseif (isset($item->device_label))
    <span>{{ $item->device_label }} <small class="text-muted">{{ __('Unmonitored') }}</small></span>
@endif
@foreach ($item->targetsList ?? [] as $target => $name)
    <span class="label label-default">{{ str_starts_with($target, 'g') ? __('Group') : (str_starts_with($target, 'l') ? __('Location') : __('Device')) }} · {{ $name }}</span>
@endforeach
