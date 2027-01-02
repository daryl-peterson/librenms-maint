@extends('layouts.librenmsv1')
@section('title', __('Notification & Automation Settings'))
@section('content')
@include('maint::settings-styles')
<section class="panel panel-default maint-settings" style="max-width:970px">
    <div class="panel-heading">@include('maint::navigation', ['current' => 'maint.automation'])</div>
    <form class="panel-body" method="post" action="{{ route('maint.automation') }}">
        @csrf
        <h1 class="h4">{{ __('Notification & Automation Settings') }}</h1>
        @if (session('maint_saved'))<p class="alert alert-success">{{ __('Rules saved.') }}</p>@endif
        @if (isset($errors) && $errors->any())<p class="alert alert-danger">{{ $errors->first() }}</p>@endif
        @if ($failed)<p class="alert alert-warning">{{ __('Failed deliveries after retries') }} · {{ $failed }}</p>@endif
        <p>{{ __('Enable only the messages you want to send. Uses the LibreNMS scheduler and mail configuration. Messages go individually to assigned technicians or to subscribers and the customer addresses entered on each notice.') }}</p>
        <table class="table table-condensed notification-events">
            <thead><tr><th>{{ __('Event') }}</th><th>{{ __('Technicians') }}</th><th>{{ __('Customers') }}</th></tr></thead>
            @foreach ($events as $code => $label)
                <tr><td>{{ __($label) }}</td>
                    @foreach (['team','customer'] as $group)
                        <td>
                            @if ($group === 'customer' && in_array($code, ['assigned','expiry']))
                                <span class="text-muted unavailable">—</span>
                            @else
                                <label>
                                    <input type="checkbox" aria-label="{{ $group }} {{ $label }}" name="{{ $group }}[]" value="{{ $code }}" @checked(in_array($code, $rules[$group]))>
                                    <span class="recipient">{{ $group === 'team' ? __('Technicians') : __('Customers') }}</span>
                                </label>
                            @endif
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </table>
        <div class="form-group">
            <label for="repeat-hours">{{ __('Repeat enabled overdue emails') }}</label>
            <select id="repeat-hours" name="repeat_hours" class="form-control">
                @foreach ([0 => 'Once only', 1 => 'Hourly', 4 => 'Every 4 hours', 12 => 'Every 12 hours', 24 => 'Daily'] as $hours => $label)
                    <option value="{{ $hours }}" @selected((int) $rules['repeat_hours'] === $hours)>{{ __($label) }}</option>
                @endforeach
            </select>
            <a href="{{ route('maint.subscribers') }}">{{ __('Manage customer subscriptions') }}</a>
        </div>
        <label for="subject">{{ __('Email subject') }}</label>
        <input class="form-control" name="subject" id="subject" required maxlength="180" value="{{ old('subject',$rules['subject']) }}">
        <label for="body">{{ __('Email message') }}</label>
        <textarea class="form-control" name="body" id="body" rows="6" required maxlength="4000">{{ old('body', $rules['body']) }}</textarea>
        <p class="help-block">{{ __('Shared template. Keep all text public. Available fields') }} · {company} {event} {title} {start} {end} {message} {url}</p>
        <div class="checkbox"><label><input type="checkbox" name="start" value="1" @checked($rules['start'])> {{ __('Start opted-in, published scheduled notices automatically during their window.') }}</label></div>
        <label for="start_message">{{ __('Public start message') }}</label>
        <textarea class="form-control" name="start_message" id="start_message" required maxlength="2000">{{ old('start_message', $rules['start_message']) }}</textarea>
        <div class="checkbox"><label><input type="checkbox" name="end" value="1" @checked($rules['end'])> {{ __('Offer to end linked native alert suppression during confirmed completion. Requires permission and explicit selection on each notice.') }}</label></div>
        <button class="btn btn-primary">{{ __('Save rules') }}</button>
    </form>
</section>
@endsection
