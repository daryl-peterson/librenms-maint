@extends('layouts.librenmsv1')
@section('title', __('Maintenance history'))
@section('content')
<div class="container-fluid">
    <div class="row">
        <div class="col-xs-12 col-lg-6">
            <section class="panel panel-default">
                <div class="panel-heading">@include('maint::navigation', ['current' => 'maint.items.history'])</div>
                @if ($databaseStatus !== \DRP\Maint\MaintenanceDatabase::Ready)
                    <div class="panel-body">
                        <div class="alert alert-warning">{{ __($databaseStatus->value) }}
                            <a class="alert-link" href="{{ route('plugin.settings', ['plugin' => \DRP\Maint\PluginProvider::NAME]) }}">{{ __('Open Database Settings') }}</a>
                        </div>
                    </div>
                @else
                    <div class="panel-body">
                        <a class="btn btn-default btn-sm" href="{{ route('maint.reports') }}">{{ __('Completion report') }}</a>
                        <a class="btn btn-default btn-sm" href="{{ route('maint.reports', ['csv' => 1]) }}"><i class="fa fa-download" aria-hidden="true"></i> {{ __('Export history CSV') }}</a>
                    </div>
                    <ul class="list-group">
                        @forelse ($history as $item)
                            <li class="list-group-item">
                                <p>
                                    <strong>{{ $item->kind === 'notice' ? __('Closed maintenance notice') : __('Completed to-do') }}</strong>
                                    @include('maint::device')
                                </p>
                                @if ($item->kind === 'notice')
                                    @include('maint::window')
                                @endif
                                @if ($item->kind === 'notice')<strong>{{ $item->title }}</strong>@endif
                                <p style="white-space:pre-wrap;overflow-wrap:anywhere">{{ $item->message }}</p>
                                <small class="text-muted">
                                    {{ __('Created') }} {{ $item->created_at }} ·
                                    <span class="label label-success">{{ __('Completed') }}</span> {{ $item->completed_at }}
                                </small>
                                <form method="post" action="{{ route('maint.items.reopen', $item->id) }}" style="margin-top:8px">
                                    @csrf
                                    @if ($item->kind === 'notice')
                                        @include('maint::duplicate')
                                        <a class="btn btn-default btn-xs" href="{{ route('maint.progress.show', $item->id) }}" title="{{ __('Progress') }}" aria-label="{{ __('Progress') }}"><i class="fa fa-tasks" aria-hidden="true"></i></a>
                                    @endif
                                    <button type="submit" class="btn btn-default btn-xs">
                                        <i class="fa fa-undo" aria-hidden="true"></i>
                                        {{ $item->kind === 'notice' ? __('Reopen notice') : __('Reopen to-do') }}
                                    </button>
                                    @if ($item->schedule_id)
                                        <a class="btn btn-default btn-xs" href="{{ route('maint.native', $item->id) }}" title="{{ __('Review or end schedule') }}"><i class="fa fa-calendar" aria-hidden="true"></i> {{ __('Review or end schedule') }}</a>
                                    @endif
                                    <a class="btn btn-danger btn-xs" href="{{ route('maint.items.confirm-delete', $item->id) }}" title="{{ __('Delete') }}" aria-label="{{ __('Delete') }}"><i class="fa fa-trash" aria-hidden="true"></i></a>
                                </form>
                            </li>
                        @empty
                            <li class="list-group-item text-muted">{{ __('No closed notices or completed to-dos on this page.') }}</li>
                        @endforelse
                    </ul>
                    @if ($history->hasPages())
                        <nav class="panel-footer" aria-label="{{ __('History pages') }}">
                            @unless ($history->onFirstPage())
                                <a href="{{ route('maint.items.history', ['page' => $history->currentPage() - 1]) }}">{{ __('Newer') }}</a>
                            @endunless
                            <span style="margin:0 10px">{{ __('Page :number', ['number' => $history->currentPage()]) }}</span>
                            @if ($history->hasMorePages())
                                <a href="{{ route('maint.items.history', ['page' => $history->currentPage() + 1]) }}">{{ __('Older') }}</a>
                            @endif
                        </nav>
                    @endif
                @endif
            </section>
        </div>
    </div>
</div>
@endsection
