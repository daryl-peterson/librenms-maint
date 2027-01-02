@extends('layouts.librenmsv1')
@section('title', __('Maintenance calendar'))
@section('content')
<style>
    .maint-calendar-panel { container-type:inline-size }
    .maint-empty-day, .maint-month-index, .maint-calendar-panel .back-to-dates { display:none }
    .maint-calendar-form { display:flex; flex-wrap:wrap; gap:6px }
    .maint-calendar-form .form-control { width:auto; max-width:100%; min-width:0 }
    .maint-calendar-options { display:contents }
    .maint-filter-toggle[aria-expanded="false"] + .maint-calendar-options { display:none }
    .maint-calendar-options a { grid-column:1/-1 }
    .maint-week-grid { display:grid; grid-template-columns:repeat(7,minmax(0,1fr)) }
    #maint-calendar [data-date] { border:1px solid #8895a544; padding:8px; min-height:95px; scroll-margin-top:80px }
    @container (max-width:980px) {
        .maint-calendar-form { display:grid; grid-template-columns:minmax(0,1fr) minmax(0,1.35fr) }
        .maint-calendar-form .form-control { width:100%; height:42px; font-size:16px }
        .maint-calendar-form .maint-filter-toggle { display:block }
        .maint-calendar-panel .btn { min-height:42px; min-width:42px }
        .maint-calendar-panel a.btn { display:inline-flex; align-items:center; justify-content:center }
        .maint-calendar-panel .calendar-tools { display:flex; justify-content:space-between }
        .maint-drag-hint, .maint-grid-empty, .maint-week-grid[data-ready] [data-date]:not([data-selected]) { display:none }
        .maint-empty-day { display:block; margin-top:8px }
        .maint-month-index { display:grid; grid-template-columns:repeat(7,minmax(0,1fr)); text-align:center; margin:0 0 14px; scroll-margin-top:80px }
        .maint-month-index > * { padding:5px 0; min-width:0 }
        .maint-month-index > button { background:transparent; cursor:pointer; min-height:45px; border:1px solid #8895a544; font-variant-numeric:tabular-nums }
        .maint-month-index [data-today] { box-shadow:inset 0 3px #238875; font-weight:bold }
        .maint-month-index .has-events { background:#337ab716; font-weight:bold }
        .maint-month-index button[aria-pressed="true"] { background:#24669b; color:white; border-radius:5px }
        .maint-month-index .has-events::after { content:''; display:block; width:7px; height:7px; background:currentColor; border-radius:50%; margin:3px auto 0 }
        .maint-week-grid { display:block }
        #maint-calendar [data-date] { margin-bottom:10px; border-radius:6px }
        .maint-calendar-panel .back-to-dates { display:inline-block; padding:8px 0; border:0; background:transparent; cursor:pointer }
    }
</style>
<section class="panel panel-default maint-calendar-panel">
    <div class="panel-heading">@include('maint::navigation', ['current' => 'maint.calendar'])</div>
    <div class="panel-body">
        @if (isset($errors) && $errors->any())<p class="alert alert-danger">{{ $errors->first() }}</p>@endif
        <h1 class="h4">{{ __('Maintenance calendar') }}@if ($mode !== 'month') · {{ $first->format('M j, Y').' – '.$last->subDay()->format('M j, Y') }}@endif</h1>
        <form method="get" action="{{ route('maint.calendar') }}" class="maint-calendar-form">
            <input type="hidden" name="remember" value="1">
            <select class="form-control" name="mode" aria-label="{{ __('Calendar view') }}">
                @foreach (['month' => 'Month','week' => 'Week','agenda' => '30-day agenda'] as $key => $label)
                    <option value="{{ $key }}" @selected($mode === $key)>{{ __($label) }}</option>
                @endforeach
            </select>
            <input type="date" aria-label="{{ __('Calendar date') }}" name="date" class="form-control" value="{{ $date->toDateString() }}">
            <button type="button" class="btn btn-default maint-filter-toggle" aria-controls="maint-calendar-options" aria-expanded="true">
                <i class="fa fa-filter" aria-hidden="true"></i> {{ __('Filters') }}
                @php($filterCount = count(array_filter(array_diff_key($filters, ['date' => 1, 'mode' => 1]))))
                @if ($filterCount)<span class="badge">{{ $filterCount }}</span>@endif
            </button>
            <div id="maint-calendar-options" class="maint-calendar-options">
                @foreach (['device','location'] as $field)
                    <input class="form-control" name="{{ $field }}" placeholder="{{ __(ucfirst($field)) }}" aria-label="{{ __(ucfirst($field)) }}" value="{{ $filters[$field] ?? '' }}">
                @endforeach
                @foreach (['technician' => $teams, 'status' => $states] as $name => $choices)
                    <select name="{{ $name }}" class="form-control" aria-label="{{ __(ucfirst($name)) }}">
                        <option value="">{{ __(ucfirst($name)) }}</option>
                        @foreach ($choices as $key => $label)
                            <option value="{{ $key }}" @selected(($filters[$name] ?? '') == $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                @endforeach
                <a class="btn btn-default" href="{{ route('maint.calendar', ['clear' => 1, 'date' => $date->toDateString()]) }}">{{ __('Reset filters and view') }}</a>
            </div>
            <button class="btn btn-primary">{{ __('Apply') }}</button>
        </form>
        <p class="calendar-tools" style="margin:14px 0">
            <span class="btn-group" role="group" aria-label="{{ __('Calendar navigation') }}" style="margin-right:8px">
                <a class="btn btn-default btn-sm" href="{{ route('maint.calendar', ['date' => $shift(-1)->toDateString()] + $filters) }}"
                   title="{{ __('Previous') }}" aria-label="{{ __('Previous') }}">
                    <i class="fa fa-chevron-left" aria-hidden="true"></i>
                </a>
                <a class="btn btn-default btn-sm" href="{{ route('maint.calendar', ['date' => now(config('app.timezone'))->toDateString()] + $filters) }}"
                   title="{{ __('Today') }}" aria-label="{{ __('Today') }}">
                    <i class="fa fa-calendar-check-o" aria-hidden="true"></i>
                </a>
                <a class="btn btn-default btn-sm" href="{{ route('maint.calendar', ['date' => $shift(1)->toDateString()] + $filters) }}"
                   title="{{ __('Next') }}" aria-label="{{ __('Next') }}">
                    <i class="fa fa-chevron-right" aria-hidden="true"></i>
                </a>
            </span>
            <a class="btn btn-default btn-sm" href="{{ route('maint.calendar', ['ics' => 1] + $filters) }}"
               title="{{ __('Export private calendar (.ics)') }}" aria-label="{{ __('Export private calendar (.ics)') }}">
                <i class="fa fa-download" aria-hidden="true"></i>
            </a>
        </p>
        @if ($mode !== 'agenda')
            <p class="help-block maint-drag-hint">{{ __('Drag an open notice to another date to review the new window before saving. You can also edit the dates using the pencil.') }}</p>
            <div class="maint-month-index" id="maint-dates" data-initial="{{ $date->toDateString() }}">
                @foreach (['Mo','Tu','We','Th','Fr','Sa','Su'] as $weekday)
                    <strong>{{ __($weekday) }}</strong>
                @endforeach
                @foreach ($days as $key => $entries)
                    @php($day = \Carbon\CarbonImmutable::parse($key))
                    <button type="button" aria-controls="maint-day-{{ $key }}"
                       @class(['has-events' => count($entries) > 0, 'text-muted' => $mode === 'month' && $day->month !== $date->month])
                       aria-label="{{ $day->format('l, F j, Y') }} · {{ count($entries) }} {{ __('notices') }}"
                       @if ($key === $now->toDateString()) data-today @endif>{{ $day->day }}</button>
                @endforeach
            </div>
        @endif
        <div id="maint-calendar">
            <div @class(['maint-week-grid' => $mode !== 'agenda'])>
                @foreach ($days as $key => $entries)
                    @continue($mode === 'agenda' && ! $entries)
                    <div id="maint-day-{{ $key }}" data-date="{{ $key }}" tabindex="-1" style="{{ $key === $now->toDateString() ? 'box-shadow:inset 0 3px #238875' : '' }}">
                        <strong>{{ \Carbon\Carbon::parse($key)->format('D M j') }}</strong>
                        @foreach ($entries as $entry)
                            @php($tone = match ($entry->state) { 'overdue','delayed'=>'#b13d29', 'scheduled'=>'#2066ac', 'completed'=>'#148164', default=>'#946307' })
                            @unless ($entry->completed_at)
                                <a class="pull-right btn btn-default btn-xs" title="{{ __('Edit notice') }}" aria-label="{{ __('Edit notice') }}" href="{{ route('maint.items.edit', $entry->id) }}"><i class="fa fa-pencil" aria-hidden="true"></i></a>
                            @endunless
                            <a @if (!$entry->completed_at && $mode !== 'agenda') draggable="true" data-editor="{{ route('maint.items.edit', ['id' => $entry->id, 'revision' => $entry->revision]) }}" @endif href="{{ $entry->url }}" style="display:block;padding:5px 8px;margin:6px 0;border-left:4px solid {{ $tone }};background:#8598ab12;overflow-wrap:anywhere">
                                <small>{{ __($states[$entry->state]) }} · {{ substr($entry->starts_at,11,5) }} – {{ substr($entry->ends_at,11,5) }}</small><br>
                                {{ \Illuminate\Support\Str::limit($entry->title, 100) }}
                                @if ($entry->overlap)<strong class="text-danger"> · {{ __('Check overlap') }}</strong>@endif
                                <small style="display:block">{{ $teams->only($entry->team)->implode(', ') }}</small>
                            </a>
                        @endforeach
                        @if (!$entries)
                            <p class="maint-empty-day text-muted">{{ array_filter(array_diff_key($filters, ['date' => 1, 'mode' => 1])) ? __('No events match these filters.') : __('No events scheduled.') }}</p>
                        @endif
                        @if ($mode !== 'agenda')
                            <button type="button" class="back-to-dates text-primary">{{ __('Back to dates') }}</button>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
        @if (! array_filter($days))<p @class(['maint-grid-empty' => $mode !== 'agenda'])>{{ __('No maintenance matches this view.') }}</p>@endif
        <small class="text-muted">{{ __('All times in') }} {{ config('app.timezone') }}</small>
    </div>
</section>
@endsection

@push('scripts')
<script>
(() => {
    const calendar = document.getElementById('maint-calendar');
    const dates = document.getElementById('maint-dates');
    if (dates) {
        const grid = calendar.querySelector('.maint-week-grid');
        // LibreNMS sets a site-wide base URL, so fragment links would open the dashboard.
        const buttons = Array.from(dates.querySelectorAll('button[aria-controls]'));
        const detailsFor = button => document.getElementById(button.getAttribute('aria-controls'));
        function selectDay(button) {
            for (const day of buttons) {
                day.setAttribute('aria-pressed', String(day === button));
                detailsFor(day).toggleAttribute('data-selected', day === button);
            }
        }
        for (const button of buttons) {
            const details = detailsFor(button);
            button.addEventListener('click', () => {
                selectDay(button);
                details.focus({preventScroll: true});
                details.scrollIntoView({block: 'nearest'});
            });
            details.querySelector('.back-to-dates').addEventListener('click', () => {
                button.focus({preventScroll: true});
                dates.scrollIntoView({block: 'start'});
            });
        }
        selectDay(buttons.find(button => detailsFor(button).dataset.date === dates.dataset.initial) || buttons[0]);
        grid.setAttribute('data-ready', '');
    }
    const toggle = document.querySelector('.maint-filter-toggle');
    const options = document.getElementById('maint-calendar-options');
    toggle.setAttribute('aria-expanded', String(calendar.clientWidth > 980 || [...options.querySelectorAll('input,select')].some(field => field.value)));
    toggle.addEventListener('click', () => {
        toggle.setAttribute('aria-expanded', String(toggle.getAttribute('aria-expanded') !== 'true'));
    });
    let source;
    calendar.addEventListener('dragstart', event => {
        source = event.target.closest('[data-editor]');
        if (!source) return;
        event.dataTransfer.setData('text/plain', source.textContent.trim());
        event.dataTransfer.effectAllowed = 'move';
    });
    calendar.addEventListener('dragend', () => { source = null; });
    for (const cell of calendar.querySelectorAll('[data-date]')) {
        cell.addEventListener('dragover', event => {
            if (!source) return;
            event.preventDefault();
            cell.style.outline = '2px solid #337ab7';
        });
        cell.addEventListener('dragleave', () => { cell.style.outline = ''; });
        cell.addEventListener('drop', event => {
            if (!source) return;
            event.preventDefault();
            cell.style.outline = '';
            const url = new URL(source.dataset.editor);
            url.searchParams.set('move', cell.dataset.date);
            window.location.assign(url);
        });
    }
})();
</script>
@endpush
