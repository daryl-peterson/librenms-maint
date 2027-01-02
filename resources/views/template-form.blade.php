@extends('layouts.librenmsv1')
@section('title', $editing ? __('Edit template') : __('New template'))
@section('content')
@include('maint::editor-styles')
@include('maint::settings-styles')
<div class="panel panel-default maint-editor-panel maint-settings">
    <div class="panel-heading">@include('maint::navigation', ['current' => 'maint.templates'])</div>
    <div class="panel-body">
        <div class="row">
            <div class="col-sm-7">
                <h1 class="h4">{{ $editing ? __('Edit template') : __('New template') }}</h1>
                @if (isset($errors) && $errors->any()) <div class="alert alert-danger">{{ $errors->first() }}</div> @endif
                @php($draft = json_decode($editing->draft ?? '{}', true))
                <form method="post" action="{{ route('maint.templates') }}">
                    @csrf
                    @if ($editing)<input type="hidden" name="id" value="{{ $editing->id }}">
                        <input type="hidden" name="revision" value="{{ old('revision', \DRP\Maint\Workflow::revision($editing)) }}">
                    @endif
                    <label for="name">{{ __('Template name') }}</label>
                    <input class="form-control" name="name" id="name" required maxlength="100" value="{{ old('name', $editing->name ?? '') }}">
                    <label for="minutes">{{ __('Duration in minutes') }}</label>
                    <input class="form-control" name="minutes" type="number" min="1" max="525600" id="minutes" required value="{{ old('minutes', $editing->minutes ?? 60) }}">
                    <label for="message">{{ __('Internal description') }}</label>
                    <textarea class="form-control" name="message" id="message" maxlength="4000" required>{{ old('message', $editing->message ?? '') }}</textarea>
                    <label for="tasks">{{ __('Checklist, one task per line') }}</label>
                    <textarea class="form-control" name="tasks" id="tasks" maxlength="16000" rows="4">{{ old('tasks', $editing->tasks ?? '') }}</textarea>
                    <h3 class="h5">{{ __('Optional customer draft · review before publishing') }}</h3>
                    <label for="title">{{ __('Maintenance title') }}</label>
                    <input class="form-control" name="title" id="title" maxlength="160" value="{{ old('title', $draft['title'] ?? '') }}">
                    <label for="service">{{ __('Affected service') }}</label>
                    <input class="form-control" name="service" id="service" maxlength="160" value="{{ old('service', $draft['service'] ?? '') }}">
                    <label for="area">{{ __('Affected area') }}</label>
                    <input class="form-control" name="area" id="area" maxlength="200" value="{{ old('area', $draft['area'] ?? '') }}">
                    <label for="impact">{{ __('Service impact') }}</label>
                    <select class="form-control" name="impact" id="impact">
                        <option value="">{{ __('Not specified') }}</option>
                        @foreach (\DRP\Maint\ProgressController::IMPACTS as $key => $text)
                            <option value="{{ $key }}" @selected(old('impact', $draft['impact'] ?? '') === $key)>{{ __($text) }}</option>
                        @endforeach
                    </select>
                    <label for="body">{{ __('Customer message') }}</label>
                    <textarea class="form-control" name="body" id="body" maxlength="2000">{{ old('body', $draft['body'] ?? '') }}</textarea>
                    <div class="maint-actions">
                        <button class="btn btn-primary" style="margin-top:12px" title="{{ __('Save template') }}"><i class="fa fa-save" aria-hidden="true"></i> {{ __('Save template') }}</button>
                        <a class="btn btn-default" style="margin-top:12px" href="{{ route('maint.templates') }}" title="{{ __('Cancel') }}"><i class="fa fa-times" aria-hidden="true"></i> {{ __('Cancel') }}</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
