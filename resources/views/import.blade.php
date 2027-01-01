@extends('layouts.librenmsv1')
@section('title', __('Import LibreNMS schedule'))
@section('content')
<div class="panel panel-default" style="max-width:850px">
    <div class="panel-heading">@include('maint::navigation', ['current' => 'maint.items.notice'])</div>
    <div class="panel-body">
        <h1 class="h4">{{ __('Import LibreNMS schedule') }}</h1>
        <p>{{ __('Create a private notice for one assigned device. The original schedule and alert behavior stay unchanged.') }}</p>
        @if (isset($errors) && $errors->any())
            <div class="alert alert-danger">{{ $errors->first() }}</div>
        @endif
        @if ($schedules->isEmpty())
            <p>{{ __('No current or upcoming schedules found.') }}</p>
        @else
            <form method="get" action="{{ route('maint.items.import') }}">
                <label for="schedule">{{ __('Current and upcoming schedules') }}</label>
                <select id="schedule" name="schedule_id" class="form-control" required>
                    @foreach ($schedules as $entry)
                        <option value="{{ $entry->schedule_id }}" @selected($entry->is($schedule))>#{{ $entry->schedule_id }} · {{ $entry->title }} · {{ $entry->recurring ? __('Recurring') : $entry->start }}</option>
                    @endforeach
                </select>
                <button class="btn btn-default" style="margin-top:10px" title="{{ __('Review schedule') }}"><i class="fa fa-calendar" aria-hidden="true"></i> {{ __('Review schedule') }}</button>
            </form>
        @endif
        @if ($schedule)
            <hr>
            <h2 class="h4">#{{ $schedule->schedule_id }} · {{ $schedule->title }}</h2>
            @if ($devices->isEmpty() || ! $window)
                <p>{{ __('No visible assigned devices or eligible upcoming window.') }}</p>
            @else
                <form method="post" action="{{ route('maint.items.import', ['schedule_id' => $schedule->schedule_id]) }}">
                    @csrf
                    <label for="target">{{ __('Assigned device') }}</label>
                    <select id="target" class="form-control" name="device_id" required>
                        @foreach ($devices as $id => $hostname)
                            <option value="{{ $id }}" @selected((int) old('device_id') === $id)>{{ $hostname }}</option>
                        @endforeach
                    </select>
                    @foreach (['starts_at' => 'Start', 'ends_at' => 'Stop'] as $key => $label)
                        <label for="{{ $key }}">{{ __($label) }} ({{ config('app.timezone') }})</label>
                        <input type="datetime-local" class="form-control" id="{{ $key }}" name="{{ $key }}" required value="{{ old($key, $window[$loop->index]->format('Y-m-d\TH:i')) }}">
                    @endforeach
                    <button type="submit" class="btn btn-primary" style="margin-top:10px" title="{{ __('Import private notice') }}"><i class="fa fa-download" aria-hidden="true"></i> {{ __('Import private notice') }}</button>
                </form>
            @endif
        @endif
    </div>
</div>
@endsection
