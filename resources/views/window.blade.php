@if ($item->starts_at && $item->ends_at)
    <p><strong>{{ __('Start') }}</strong> {{ $item->starts_at }} · <strong>{{ __('Stop') }}</strong> {{ $item->ends_at }} ({{ config('app.timezone') }})</p>
@else
    <p class="text-muted">{{ __('Maintenance window not set') }}</p>
@endif
@foreach ($item->schedules ?? [] as $schedule)
    <details>
        <summary>{{ __('LibreNMS maintenance') }} #{{ $schedule->schedule_id }} · {{ $schedule->title }} · {{ $schedule->behavior->name }}</summary>
        <p>{{ $schedule->start }} – {{ $schedule->end }} ({{ config('app.timezone') }})
            @if ($schedule->recurring) · {{ __('Recurring') }} {{ implode(', ', $schedule->recurring_day) }} @endif
            <a href="{{ route('alert-schedule.index') }}">{{ __('Open scheduled maintenance') }}</a>
        </p>
    </details>
@endforeach
@if ($item->expiring ?? false)
    <p class="text-danger">{{ __('Alert suppression expires within 15 minutes. Verify coverage before continuing work.') }}</p>
@endif
@foreach ($item->conflicts ?? [] as $other)
    <p class="text-warning">{{ __('Partial overlap') }} #{{ $other->schedule_id }} · {{ $other->title }} · {{ $other->start }} – {{ $other->end }}</p>
@endforeach
