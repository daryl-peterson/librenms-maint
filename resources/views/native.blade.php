@extends('layouts.librenmsv1')
@section('title', __('LibreNMS schedule'))
@section('content')
<div class="panel panel-default" style="max-width:860px">
    <div class="panel-heading">@include('maint::navigation', ['current' => 'maint.items.notice'])</div>
    <div class="panel-body">
        <h1 class="h4">{{ __('LibreNMS schedule') }} · #{{ $item->id }}</h1>
        @if (isset($errors) && $errors->any()) <div class="alert alert-danger">{{ $errors->first() }}</div> @endif
        @if (session('maint_success')) <div class="alert alert-success">{{ session('maint_success') }}</div> @endif
        <p>{{ $item->message }}</p>
        @include('maint::device')
        @include('maint::window')
        @foreach ($upcoming as $other)
            <p class="text-warning">{{ __('Possible overlap during the next 60 minutes of extension') }} · #{{ $other->schedule_id }} {{ $other->title }} · {{ $other->start }} – {{ $other->end }}</p>
        @endforeach
        <p>{{ __('Changes here affect real LibreNMS alerts. Customer updates are published separately.') }}</p>
        @if ($item->completed_at)
            <div class="alert alert-info">{{ __('Notice closed. Closing a notice leaves the native schedule unchanged. Review its status below.') }}</div>
        @endif
        @if ($linked)
            <p><strong>{{ __('Linked schedule') }} #{{ $linked->schedule_id }}</strong> · {{ $linked->title }} · {{ $linked->behavior->name }} · {{ $linked->start }} – {{ $linked->end }}</p>
        @endif
        @if ($item->schedule_id && ! $linked)
            <p>{{ __('Linked schedule no longer exists. Review maintenance in LibreNMS.') }}</p>
        @elseif ($linked?->recurring)
            <p>{{ __('Manage recurring windows in LibreNMS to avoid changing the whole series.') }}</p>
        @elseif ($item->ends_at && $item->ends_at > now()->toDateTimeString() && (! $item->completed_at || ($linked && $linked->start->isPast() && $linked->end->isFuture())))
            @if ($item->reminder)<p class="text-warning">{{ $item->reminder }}</p>@endif
            <form action="{{ route('maint.native', $item->id) }}" method="post">
                @csrf
                <input type="hidden" name="revision" value="{{ $revision }}">
                @if (! $linked)
                    <label for="schedule-title">{{ __('Schedule title') }}</label>
                    <input class="form-control" type="text" name="title" id="schedule-title" maxlength="255" required value="{{ old('title', $item->title ?? 'Maintenance #'.$item->id) }}">
                    <label for="behavior">{{ __('Alert behavior') }}</label>
                    <select class="form-control" name="behavior" id="behavior" required>
                        <option value="">{{ __('Choose alert behavior') }}</option>
                        <option value="1">{{ __('Skip Alerts') }}</option>
                        <option value="2">{{ __('Mute Alerts') }}</option>
                        <option value="3">{{ __('Run Alerts') }}</option>
                    </select>
                @elseif (! $item->completed_at)
                    <label for="minutes">{{ __('Extend both the notice and native schedule') }}</label>
                    <select class="form-control" name="minutes" id="minutes">
                        @foreach ([15, 30, 60] as $minutes)
                            <option value="{{ $minutes }}">+{{ $minutes }} {{ __('minutes') }}</option>
                        @endforeach
                    </select>
                @endif
                @unless ($item->completed_at)
                    <div class="checkbox"><label><input type="checkbox" name="overlap" value="1"> {{ __('I reviewed other schedules and accept overlapping windows.') }}</label></div>
                @endunless
                <div class="checkbox"><label><input type="checkbox" name="confirm" value="1" required> {{ __('I confirm this change to LibreNMS alert handling for the selected targets.') }}</label></div>
                <button type="submit" class="btn btn-primary" name="operation" value="{{ ! $linked ? 'create' : ($item->completed_at ? 'end' : 'extend') }}">{{ ! $linked ? __('Create schedule') : ($item->completed_at ? __('End native maintenance now') : __('Extend window')) }}</button>
            </form>
        @endif
        <hr>
        <a href="{{ route('maint.progress.show', $item->id) }}">{{ __('Progress') }}</a> ·
        <a href="{{ route('alert-schedule.index') }}">{{ __('Open scheduled maintenance') }}</a>
    </div>
</div>
@endsection
