@extends('layouts.librenmsv1')
@section('title', __('Confirm deletion'))
@section('content')
<div class="container-fluid">
    <div class="row">
        <div class="col-xs-12 col-lg-6">
            <section class="panel panel-default">
                <div class="panel-heading">@include('maint::navigation')</div>
                <div class="panel-body">
                    @if (session('maint_changed'))
                        <div class="alert alert-warning" role="alert">{{ session('maint_changed') }}</div>
                    @endif
                    <h1 class="h4">{{ $item->kind === 'notice' ? __('Delete this maintenance notice?') : __('Delete this to-do?') }}</h1>
                    @include('maint::device')
                    @if ($item->kind === 'notice')<strong>{{ $item->title }}</strong>@endif
                    <blockquote style="white-space:pre-wrap;overflow-wrap:anywhere">{{ $item->message }}</blockquote>
                    <p class="text-muted">{{ __('Created') }} {{ $item->created_at }}</p>
                    <p>{{ __('This permanently deletes the item. You cannot reopen it from History.') }}</p>
                    @if ($item->kind === 'notice')
                        <p>{{ __('All progress notes and public updates will also be deleted. Checklist tasks will stay in To-Dos or History. The audit log and native schedule will be retained.') }}</p>
                    @endif
                    <form method="post" action="{{ route('maint.items.destroy', $item->id) }}">
                        @csrf
                        @method('DELETE')
                        <input type="hidden" name="revision" value="{{ $revision }}">
                        <a class="btn btn-default" href="{{ route($current) }}" title="{{ __('Cancel') }}"><i class="fa fa-times" aria-hidden="true"></i> {{ __('Cancel') }}</a>
                        <button class="btn btn-danger" type="submit" name="confirm" value="yes">{{ __('Delete permanently') }}</button>
                    </form>
                </div>
            </section>
        </div>
    </div>
</div>
@endsection
