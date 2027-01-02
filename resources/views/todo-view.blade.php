@extends('layouts.librenmsv1')
@section('title', __('View to-do'))
@section('content')
@include('maint::editor-styles')
<section class="panel panel-default maint-editor-panel" style="max-width:900px;overflow-wrap:anywhere">
    <div class="panel-heading">@include('maint::navigation', ['current' => 'maint.items.todo'])</div>
    <div class="panel-body">
        <a class="btn btn-default btn-sm pull-right" href="{{ route('maint.items.todo', request()->only('mine')) }}">
            <i class="fa fa-arrow-left" aria-hidden="true"></i> {{ __('Back to list') }}
        </a>
        <h1 class="h4">{{ __('To-Do') }} #{{ $item->id }}@if (filled($item->title)) · {{ $item->title }}@endif</h1>
        <p>@include('maint::priority')</p>
        <dl>
            <dt>{{ __('Device') }}</dt>
            <dd>
                @if ($item->device_id || isset($item->device_label))
                    @include('maint::device')
                @else
                    {{ __('Unassigned') }}
                @endif
            </dd>
            <dt>{{ __('Primary technician') }}</dt>
            <dd>{{ $item->technician_id ? $technicians->get($item->technician_id, __('Unavailable')) : __('Unassigned') }}</dd>
            <dt>{{ __('Maintenance') }}</dt>
            <dd>
                @if ($item->parent_id)
                    @include('maint::todo-parent')
                @else
                    {{ __('Standalone') }}
                @endif
            </dd>
            <dt>{{ __('Created') }}</dt>
            <dd>{{ $item->created_at }}</dd>
        </dl>
        <h2 class="h5"><strong>{{ __('Note') }}</strong></h2>
        <div class="well well-sm" style="white-space:pre-wrap">{{ filled($item->message) ? $item->message : __('No note added.') }}</div>
    </div>
</section>
@endsection
