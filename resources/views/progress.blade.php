@extends('layouts.librenmsv1')
@section('title', __('Maintenance progress'))
@section('content')
<div class="container-fluid">
    <div class="panel panel-default" style="max-width:900px">
        <div class="panel-heading">@include('maint::navigation', ['current' => $item->completed_at ? 'maint.items.history' : 'maint.items.notice'])</div>
        <div class="panel-body">
            <a class="pull-right" href="{{ route('maint.public') }}" target="_blank" rel="noopener">{{ __('View public page') }} ↗</a>
            <h1 class="h4">{{ __('Maintenance progress') }}</h1>
            <p><strong>{{ __('Internal notice') }}</strong> · {{ $item->message }}</p>
            @if ($latest)
                <form method="post" action="{{ route('maint.progress.withdraw', $item->id) }}">
                    @csrf
                    <button class="btn btn-default btn-sm">{{ __('Remove from public page') }}</button>
                    <small>{{ __('Keeps the timeline here. Previous updates will stay hidden if you publish again.') }}</small>
                </form>
            @endif
            @if (isset($errors) && $errors->any())
                <div class="alert alert-danger">{{ $errors->first() }}</div>
            @endif
            @unless ($item->completed_at)
                <hr>
                <form method="post" action="{{ route('maint.progress.store', $item->id) }}">
                    @csrf
                    <div class="form-group">
                        <label for="note">{{ __('Internal progress note') }}</label>
                        <textarea id="note" class="form-control" name="body" rows="2" required maxlength="2000">{{ old('audience') === 'internal' ? old('body') : '' }}</textarea>
                    </div>
                    <button class="btn btn-default" name="audience" value="internal">{{ __('Save internal note') }}</button>
                </form>
                <hr>
                <form method="post" action="{{ route('maint.progress.store', $item->id) }}">
                    @csrf
                    <h2 class="h4">{{ __('Customer update') }}</h2>
                    <p>{{ __('Anyone with the link can read these fields. This does not change LibreNMS alert schedules.') }}</p>
                    <div class="form-group">
                        <label for="title">{{ __('Affected service or area') }}</label>
                        <input id="title" name="title" class="form-control" required maxlength="160" value="{{ old('title', $latest->title ?? '') }}">
                    </div>
                    <div class="row">
                        @foreach (['starts_at' => 'Start', 'ends_at' => 'Expected finish'] as $key => $caption)
                            <div class="form-group col-sm-4">
                                <label for="{{ $key }}">{{ __($caption) }} ({{ config('app.timezone') }})</label>
                                <input type="datetime-local" class="form-control" id="{{ $key }}" name="{{ $key }}" required value="{{ old($key, $latest ? str_replace(' ', 'T', substr($latest->$key, 0, 16)) : '') }}">
                            </div>
                        @endforeach
                        <div class="form-group col-sm-4">
                            <label for="status">{{ __('Status') }}</label>
                            <select class="form-control" name="status" id="status">
                                @foreach ($states as $value => $text)
                                    <option value="{{ $value }}" @selected(old('status', $latest->status ?? 'scheduled') === $value)>{{ __($text) }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="public-body">{{ __('Public update') }}</label>
                        <textarea id="public-body" name="body" rows="3" required maxlength="2000" class="form-control">{{ old('audience') === 'public' ? old('body') : '' }}</textarea>
                    </div>
                    <button class="btn btn-primary" name="audience" value="public">{{ __('Publish customer update') }}</button>
                    <p class="help-block">{{ __('Close the notice to mark the work completed on the public page.') }}</p>
                </form>
            @endunless
            <h2 class="h4">{{ __('Progress history') }}</h2>
            @forelse ($updates as $update)
                <div class="list-group-item">
                    <strong>{{ $update->status === 'internal' ? __('Internal') : ($update->published ? __('Public') : __('Withdrawn')) }}</strong>
                    · {{ $update->created_at }}
                    @if ($update->title)
                        <div>{{ $update->title }} · {{ __($states[$update->status]) }} · {{ $update->starts_at }} – {{ $update->ends_at }}</div>
                    @endif
                    <div style="white-space:pre-wrap;overflow-wrap:anywhere">{{ $update->body }}</div>
                </div>
            @empty
                <p>{{ __('No updates yet.') }}</p>
            @endforelse
        </div>
    </div>
</div>
@endsection
