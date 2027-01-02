@extends('layouts.librenmsv1')
@section('title', __('Maintenance history'))
@section('content')
<style>
    #maint-history { container-type:inline-size }
    #maint-history .history-card { overflow-wrap:anywhere }
    #maint-history .history-message { white-space:pre-wrap }
    #maint-history .history-actions { margin:8px 0 0 }
    @container (max-width:1020px) {
        #maint-history .history-tools, #maint-history .history-actions, #maint-history .panel-footer {
            display:flex; flex-wrap:wrap; align-items:center; gap:8px;
        }
        #maint-history .history-tools .btn { flex:1 1 140px }
        #maint-history .btn, #maint-history .panel-footer a {
            display:inline-flex; align-items:center; justify-content:center; gap:5px;
            min-height:44px; min-width:44px; max-width:100%; white-space:normal; font-size:14px;
        }
        #maint-history .list-group { margin:0 15px 15px }
        #maint-history .history-card {
            border:1px solid #8795a766; border-radius:6px; padding:0; margin-bottom:12px;
        }
        #maint-history .history-heading { background:#337ab712; padding:9px 10px; border-radius:6px 6px 0 0 }
        #maint-history .history-heading strong { display:block }
        #maint-history .history-heading .label { white-space:normal }
        #maint-history .history-body { padding:0 10px }
        #maint-history .history-dates { display:grid; gap:6px; font-size:13px }
        #maint-history .history-dates > span:not(.history-separator) { display:grid; grid-template-columns:36% 1fr; justify-items:start; align-items:center }
        #maint-history .history-separator { display:none }
        #maint-history .history-actions { border-top:1px solid #8795a744; padding:9px 10px; justify-content:flex-end }
        #maint-history .panel-footer { justify-content:center }
    }
</style>
<div class="container-fluid">
    <div class="row">
        <div class="col-xs-12 col-lg-6">
            <section id="maint-history" class="panel panel-default">
                <div class="panel-heading">@include('maint::navigation', ['current' => 'maint.items.history'])</div>
                @if ($databaseStatus !== \DRP\Maint\MaintenanceDatabase::Ready)
                    <div class="panel-body">
                        <div class="alert alert-warning">{{ __($databaseStatus->value) }}
                            <a class="alert-link" href="{{ route('plugin.settings', ['plugin' => \DRP\Maint\PluginProvider::NAME]) }}">{{ __('Open Database Settings') }}</a>
                        </div>
                    </div>
                @else
                    <div class="panel-body history-tools">
                        <a class="btn btn-default btn-sm" href="{{ route('maint.reports') }}">{{ __('Completion report') }}</a>
                        <a class="btn btn-default btn-sm" href="{{ route('maint.reports', ['csv' => 1]) }}"><i class="fa fa-download" aria-hidden="true"></i> {{ __('Export history CSV') }}</a>
                    </div>
                    <ul class="list-group">
                        @forelse ($history as $item)
                            <li class="list-group-item history-card">
                                <p class="history-heading">
                                    <strong>{{ $item->kind === 'notice' ? __('Closed maintenance notice') : __('Completed to-do') }}</strong>
                                    @include('maint::device')
                                </p>
                                <div class="history-body">
                                    @if ($item->kind === 'notice')
                                        @include('maint::window')
                                    @endif
                                    @if ($item->kind === 'notice')<strong>{{ $item->title }}</strong>@endif
                                    <p class="history-message">{{ $item->message }}</p>
                                    <small class="text-muted history-dates">
                                        <span><strong>{{ __('Created') }}</strong> {{ $item->created_at }}</span>
                                        <span class="history-separator"> · </span>
                                        <span><span class="label label-success">{{ __('Completed') }}</span> {{ $item->completed_at }}</span>
                                    </small>
                                </div>
                                <form method="post" action="{{ route('maint.items.reopen', $item->id) }}" class="history-actions">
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
                            <li class="list-group-item text-muted">{{ __('No closed notices or completed tasks on this page.') }}</li>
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
