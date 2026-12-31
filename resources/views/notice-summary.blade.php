<div class="well well-sm" style="overflow-wrap:anywhere">
    @unless ($item->completed_at)
        <a class="pull-right" href="{{ route('maint.items.edit', $item->id) }}">{{ __('Edit notice') }}</a>
    @endunless
    <strong>{{ $item->title }}</strong>
    <div>{{ __('Affected service') }} · {{ $item->service ?: __('Not specified') }}</div>
    <div>{{ __('Affected area') }} · {{ $item->area ?: __('Not specified') }}</div>
    @unless ($item->completed_at)
        <small>{{ __('The next public update will include these details.') }}</small>
    @endunless
</div>
