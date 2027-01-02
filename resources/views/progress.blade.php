@extends('layouts.librenmsv1')
@section('title', __('Maintenance progress'))
@section('content')
@include('maint::editor-styles')
<div class="container-fluid">
    <div class="panel panel-default maint-editor-panel maint-progress" style="max-width:900px">
        <div class="panel-heading">@include('maint::navigation', ['current' => $item->completed_at ? 'maint.items.history' : 'maint.items.notice'])</div>
        <div class="panel-body">
            <a class="pull-right" href="{{ route('maint.public') }}" target="_blank" rel="noopener">{{ __('View public page') }} ↗</a>
            <h1 class="h4">{{ __('Maintenance progress') }}</h1>
            @include('maint::notice-summary')
            <p><strong>{{ __('Internal notice') }}</strong> · {{ $item->message }}</p>
            @if (\DRP\Maint\ProgressController::overdue($item))
                <div class="alert alert-warning">{{ __('Overdue · Check alert coverage and update the expected finish or publish a completion message.') }}</div>
            @endif
            @if ($item->completed_at && $item->tasks->isNotEmpty())
                <ul>
                    @foreach ($item->tasks as $task)
                        <li>{{ $task->completed_at ? __('Done') : __('Open') }} · @if (filled($task->title))<strong>{{ $task->title }}</strong> @endif{{ $task->message }}</li>
                    @endforeach
                </ul>
            @endif
            @include('maint::checklist', ['manage' => ! $item->completed_at])
            @if ($item->schedule_id)
                <a href="{{ route('maint.native', $item->id) }}">{{ __('Review linked schedule') }}</a>
            @endif
            @if ($latest)
                <form method="post" action="{{ route('maint.progress.withdraw', $item->id) }}">
                    @csrf
                    <button class="btn btn-default btn-sm" title="{{ __('Remove from public page') }}"><i class="fa fa-eye-slash" aria-hidden="true"></i> {{ __('Remove from public page') }}</button>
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
                    <button class="btn btn-default" name="audience" value="internal" title="{{ __('Save internal note') }}"><i class="fa fa-save" aria-hidden="true"></i> {{ __('Save internal note') }}</button>
                </form>
                <hr>
                <h2 class="h4">{{ __('Customer update') }}</h2>
                @include('maint::customer-update', ['quick' => false])
            @endunless
            <h2 class="h4">{{ __('Progress history') }}</h2>
            @forelse ($updates as $update)
                @php($color = match ($update->status) {
                    'scheduled' => '#2769b4', 'working' => '#b87405', 'delayed' => '#c43827',
                    'checking' => '#7853ba', 'completed' => '#008360', default => '#758290',
                })
                <div class="list-group-item" style="border-left:3px solid {{ $color }};margin-left:6px">
                    <span aria-hidden="true" style="position:absolute;left:-8px;top:14px;background:{{ $color }};width:13px;height:13px;border-radius:50%"></span>
                    <strong>{{ $update->status === 'internal' ? __('Internal') : ($update->published ? __('Public') : __('Withdrawn')) }}</strong>
                    · {{ $update->created_at }}
                    @if ($update->title)
                        <div>{{ $update->title }} · @if ($update->service) {{ $update->service }} · @endif @if ($update->area) {{ $update->area }} · @endif @if ($update->impact) {{ __(\DRP\Maint\ProgressController::IMPACTS[$update->impact]) }} · @endif {{ __($states[$update->status]) }} · {{ $update->starts_at }} – {{ $update->ends_at }}</div>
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
