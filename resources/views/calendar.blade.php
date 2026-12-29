@extends('layouts.librenmsv1')
@section('title', __('Maintenance calendar'))
@section('content')
<section class="panel panel-default">
    <div class="panel-heading">@include('maint::navigation', ['current' => 'maint.calendar'])</div>
    <div class="panel-body">
        @if (isset($errors) && $errors->any())<p class="alert alert-danger">{{ $errors->first() }}</p>@endif
        <h1 class="h4">{{ __('Maintenance calendar') }} · {{ $mode === 'month' ? $date->format('F Y') : $first->format('M j, Y').' – '.$last->subDay()->format('M j, Y') }} · {{ config('app.timezone') }}</h1>
        <form method="get" action="{{ route('maint.calendar') }}" class="form-inline">
            <select class="form-control" name="mode" aria-label="{{ __('Calendar view') }}">
                @foreach (['month' => 'Month','week' => 'Week','agenda' => '30-day agenda'] as $key => $label)
                    <option value="{{ $key }}" @selected($mode === $key)>{{ __($label) }}</option>
                @endforeach
            </select>
            <input type="date" name="date" class="form-control" aria-label="{{ __('Date') }}" value="{{ $date->toDateString() }}">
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
            <button class="btn btn-primary">{{ __('Apply') }}</button>
            <a href="{{ route('maint.calendar') }}" class="btn btn-default">{{ __('Today') }}</a>
        </form>
        <p style="margin:14px 0">
            <a href="{{ route('maint.calendar', ['date' => $shift(-1)->toDateString()] + $filters) }}">← {{ __('Previous') }}</a> ·
            <a href="{{ route('maint.calendar', ['date' => $shift(1)->toDateString()] + $filters) }}">{{ __('Next') }} →</a> ·
            <a href="{{ route('maint.calendar', ['ics' => 1] + $filters) }}">{{ __('Export private calendar (.ics)') }}</a>
        </p>
        <div style="overflow:auto">
            <div style="{{ $mode === 'agenda' ? '' : 'display:grid;grid-template-columns:repeat(7,minmax(135px,1fr));min-width:945px' }}">
                @foreach ($days as $key => $entries)
                    @continue($mode === 'agenda' && ! $entries)
                    <div style="border:1px solid #8895a544;padding:8px;min-height:95px;{{ $key === $now->toDateString() ? 'box-shadow:inset 0 3px #238875' : '' }}">
                        <strong>{{ \Carbon\Carbon::parse($key)->format('D M j') }}</strong>
                        @foreach ($entries as $entry)
                            @php($tone = match ($entry->state) { 'overdue','delayed'=>'#b13d29', 'scheduled'=>'#2066ac', 'completed'=>'#148164', default=>'#946307' })
                            <a href="{{ $entry->url }}" style="display:block;padding:5px 8px;margin:6px 0;border-left:4px solid {{ $tone }};background:#8598ab12;overflow-wrap:anywhere">
                                <small>{{ __($states[$entry->state]) }} · {{ substr($entry->starts_at,11,5) }} – {{ substr($entry->ends_at,11,5) }}</small><br>
                                {{ \Illuminate\Support\Str::limit($entry->message, 100) }}
                                @if ($entry->overlap)<strong class="text-danger"> · {{ __('Check overlap') }}</strong>@endif
                                <small style="display:block">{{ $teams->only($entry->team)->implode(', ') }}</small>
                            </a>
                        @endforeach
                    </div>
                @endforeach
            </div>
        </div>
        @if (! array_filter($days))<p>{{ __('No maintenance matches this view.') }}</p>@endif
    </div>
</section>
@endsection
