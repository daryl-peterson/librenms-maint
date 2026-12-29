@extends('layouts.librenmsv1')
@section('title', __('Maintenance audit'))
@section('content')
<section class="panel panel-default">
    <div class="panel-heading">@include('maint::navigation', ['current' => 'maint.audit'])</div>
    <div class="panel-body">
        <h1 class="h4">{{ __('Audit history') }} {{ $id ? '#'.$id : '' }}</h1>
        <form method="get" class="form-inline">
            <label for="item">{{ __('Item ID') }}</label>
            <input class="form-control" type="number" min="1" id="item" name="item" value="{{ $id ?: '' }}">
            <button class="btn btn-default">{{ __('Filter') }}</button>
            <a href="{{ route('maint.audit') }}">{{ __('All activity') }}</a>
        </form>
    </div>
    <div class="table-responsive"><table class="table table-striped">
        <thead><tr><th>{{ config('app.timezone') }}</th><th>{{ __('Operator') }}</th><th>{{ __('Item') }}</th><th>{{ __('Action') }}</th><th>{{ __('Details') }}</th></tr></thead>
        <tbody>
            @forelse ($events as $event)
                <tr><td>{{ $event->created_at }}</td><td>{{ $event->actor }}</td><td>{{ $event->item_id }}</td><td>{{ __($event->action) }}</td><td>{{ $event->details }}</td></tr>
            @empty
                <tr><td colspan="5">{{ __('No activity recorded.') }}</td></tr>
            @endforelse
        </tbody>
    </table></div>
    @if ($events->previousPageUrl()) <a href="{{ $events->previousPageUrl() }}">{{ __('Newer') }}</a> @endif
    @if ($events->nextPageUrl()) <a href="{{ $events->nextPageUrl() }}">{{ __('Older') }}</a> @endif
</section>
@endsection
