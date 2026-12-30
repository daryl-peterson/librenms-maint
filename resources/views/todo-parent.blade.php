@if ($notices->has($item->parent_id))
    <a href="{{ route('maint.progress.show', $item->parent_id) }}">{{ $notices->get($item->parent_id)->label }}</a>
@else
    <span class="text-muted">{{ __('Maintenance unavailable') }}</span>
@endif
