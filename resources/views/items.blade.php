<ul class="list-group">
    @forelse ($items->get($kind, []) as $item)
        <li class="list-group-item" id="{{ $kind }}-{{ $item->id }}">
            @include('maint::device')
            @if ($item->technician_id)
                <p>{{ __('Assigned to') }} · {{ $technicians->get($item->technician_id, __('Unavailable')) }}</p>
            @endif
            @if ($item->supporting && $item->supporting !== '[]')
                <p>{{ __('Supporting') }} · {{ $technicians->only(json_decode($item->supporting, true))->implode(', ') }}</p>
            @endif
            @if ($item->parent_id)
                <a href="{{ route('maint.progress.show', $item->parent_id) }}">{{ __('Checklist for notice') }} #{{ $item->parent_id }}</a>
            @endif
            <p style="white-space:pre-wrap;overflow-wrap:anywhere">{{ $item->message }}</p>
            @if ($kind === 'notice')
                @include('maint::window')
                @include('maint::checklist')
                @if (\DRP\Maint\ProgressController::overdue($item))
                    <p class="text-danger"><strong>{{ __('Overdue') }}</strong> · {{ __('The planned finish has passed. Check alert coverage and update customers.') }}</p>
                @endif
                @if ($item->published)
                    <a href="{{ route('maint.event', $item->id) }}">{{ __('Customer link') }}</a>
                    <p>{{ __(\DRP\Maint\ProgressController::LABELS[$item->latest->status]) }}
                        @if ($item->latest->impact) · {{ __(\DRP\Maint\ProgressController::IMPACTS[$item->latest->impact]) }} @endif
                        · {{ $item->latest->created_at }}</p>
                @endif
            @endif
            @if ($manage)
                <form method="post" action="{{ route('maint.items.complete', $item->id) }}">
                    @csrf
                    <a class="btn btn-link btn-xs" href="{{ route('maint.audit', ['item' => $item->id]) }}">{{ __('Audit') }}</a>
                    <small class="text-muted">{{ $item->created_at }}</small>
                    @if ($kind === 'notice')
                        <a class="btn btn-default btn-xs" href="{{ route('maint.native', $item->id) }}">{{ __('Schedule') }}</a>
                        <span class="label {{ $item->published ? 'label-success' : 'label-default' }}">{{ $item->published ? __('Public') : __('Internal') }}</span>
                        <a class="btn btn-primary btn-xs" href="{{ route('maint.progress.show', $item->id) }}">{{ __('Progress') }}</a>
                    @endif
                    <a class="btn btn-default btn-xs" href="{{ route('maint.items.edit', $item->id) }}">{{ __('Edit') }}</a>
                    @include('maint::close-warning')
                    <button class="btn btn-default btn-xs" type="submit">{{ $kind === 'notice' ? __('Close without message') : __('Mark complete') }}</button>
                    <a class="btn btn-danger btn-xs" href="{{ route('maint.items.confirm-delete', $item->id) }}">{{ __('Delete') }}</a>
                </form>
                @if ($kind === 'notice')
                    <details style="margin-top:10px" @if ((string) old('notice_id') === (string) $item->id) open @endif>
                        <summary class="text-primary" style="cursor:pointer">{{ __('Quick update') }}</summary>
                        @include('maint::customer-update', ['quick' => true, 'latest' => $item->latest])
                    </details>
                @endif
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
