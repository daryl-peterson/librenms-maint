@extends('layouts.librenmsv1')
@section('title', __('Maintenance templates'))
@section('content')
<div class="panel panel-default">
    <div class="panel-heading">@include('maint::navigation', ['current' => 'maint.templates'])</div>
    <div class="panel-body">
        <div class="row">
            <div class="col-sm-5">
                <h1 class="h4">{{ __('Maintenance templates') }}</h1>
                @forelse ($templates as $template)
                    <div class="list-group-item">
                        <strong>{{ $template->name }}</strong> · {{ $template->minutes }} {{ __('minutes') }}
                        <p><a href="{{ route('maint.items.notice', ['template' => $template->id]) }}">{{ __('Use template') }}</a>
                            · <a href="{{ route('maint.templates', ['edit' => $template->id]) }}">{{ __('Edit') }}</a></p>
                        <details>
                            <summary style="cursor:pointer">{{ __('Delete template') }}</summary>
                            <form method="post" action="{{ route('maint.templates') }}">
                                @csrf
                                <input type="hidden" name="id" value="{{ $template->id }}">
                                <label><input type="checkbox" required name="confirm" value="1"> {{ __('Confirm deletion') }}</label>
                                <button class="btn btn-danger btn-xs" name="operation" value="delete">{{ __('Delete') }}</button>
                            </form>
                        </details>
                    </div>
                @empty
                    <p>{{ __('Save a repeatable plan for upgrades, repairs or scheduled work.') }}</p>
                @endforelse
            </div>
            <div class="col-sm-7">
                <h2 class="h4">{{ $editing ? __('Edit template') : __('New template') }}</h2>
                @if (isset($errors) && $errors->any()) <div class="alert alert-danger">{{ $errors->first() }}</div> @endif
                @php($draft = json_decode($editing->draft ?? '{}', true))
                <form method="post" action="{{ route('maint.templates') }}">
                    @csrf
                    @if ($editing)<input type="hidden" name="id" value="{{ $editing->id }}">@endif
                    <label for="name">{{ __('Template name') }}</label>
                    <input class="form-control" name="name" id="name" required maxlength="100" value="{{ old('name', $editing->name ?? '') }}">
                    <label for="minutes">{{ __('Duration in minutes') }}</label>
                    <input class="form-control" name="minutes" type="number" min="1" max="525600" id="minutes" required value="{{ old('minutes', $editing->minutes ?? 60) }}">
                    <label for="message">{{ __('Internal description') }}</label>
                    <textarea class="form-control" name="message" id="message" maxlength="4000" required>{{ old('message', $editing->message ?? '') }}</textarea>
                    <label for="tasks">{{ __('Checklist, one task per line') }}</label>
                    <textarea class="form-control" name="tasks" id="tasks" maxlength="16000" rows="4">{{ old('tasks', $editing->tasks ?? '') }}</textarea>
                    <h3 class="h5">{{ __('Optional customer draft · review before publishing') }}</h3>
                    <label for="title">{{ __('Service or area') }}</label>
                    <input class="form-control" name="title" id="title" maxlength="160" value="{{ old('title', $draft['title'] ?? '') }}">
                    <label for="impact">{{ __('Service impact') }}</label>
                    <select class="form-control" name="impact" id="impact">
                        <option value="">{{ __('Not specified') }}</option>
                        @foreach (\DRP\Maint\ProgressController::IMPACTS as $key => $text)
                            <option value="{{ $key }}" @selected(old('impact', $draft['impact'] ?? '') === $key)>{{ __($text) }}</option>
                        @endforeach
                    </select>
                    <label for="body">{{ __('Customer message') }}</label>
                    <textarea class="form-control" name="body" id="body" maxlength="2000">{{ old('body', $draft['body'] ?? '') }}</textarea>
                    <button class="btn btn-primary" style="margin-top:12px">{{ __('Save template') }}</button>
                    @if ($editing)<a href="{{ route('maint.templates') }}">{{ __('Cancel') }}</a>@endif
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
