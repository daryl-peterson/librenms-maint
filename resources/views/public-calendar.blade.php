@php
    $monthly = isset($month);
    $anchor = $month ?? $selectedDay;
    $period = $monthly ? 'month' : 'day';
    $format = $monthly ? 'Y-m' : 'Y-m-d';
    $previous = $monthly ? $anchor->subMonth() : $anchor->subDay();
    $next = $monthly ? $anchor->addMonth() : $anchor->addDay();
@endphp
<nav class="calendar-controls" aria-label="Calendar navigation">
    <a href="{{ route('maint.public.calendar', [$period => $previous->format($format)]) }}" aria-label="Previous {{ $period }}" title="Previous {{ $period }}">‹</a>
    <h2>{{ $anchor->format($monthly ? 'F Y' : 'D, M j, Y') }}</h2>
    <a href="{{ route('maint.public.calendar', [$period => $next->format($format)]) }}" aria-label="Next {{ $period }}" title="Next {{ $period }}">›</a>
</nav>
@if ($monthly)
    <div class="month-grid">
        @foreach (['Mon','Tue','Wed','Thu','Fri','Sat','Sun'] as $weekday)
            <strong>{{ $weekday }}</strong>
        @endforeach
        @foreach ($counts as $number => $count)
            @php($date = $month->addDays($number - 1))
            <a href="{{ route('maint.public.calendar', ['day' => $date->toDateString()]) }}"
               aria-label="{{ $date->format('l, F j, Y') }} · {{ $count }} {{ $count === 1 ? 'event' : 'events' }}"
               @if ($date->isToday()) aria-current="date" @endif
               @if ($loop->first) style="grid-column:{{ $date->dayOfWeekIso }}" @endif>
                {{ $number }}
                @if ($count)<b>{{ $count }}</b>@endif
            </a>
        @endforeach
    </div>
    <p class="window">Numbers in badges show planned events. Select a day for details.</p>
@elseif ($groups->isEmpty())
    <article>No events scheduled.</article>
@endif
