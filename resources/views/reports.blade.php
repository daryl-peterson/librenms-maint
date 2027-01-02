@extends('layouts.librenmsv1')
@section('title', __('Maintenance reports'))
@section('content')
@include('maint::settings-styles')
<section class="panel panel-default maint-settings">
    <div class="panel-heading">@include('maint::navigation', ['current' => 'maint.reports'])</div>
    <div class="panel-body">
        <h1 class="h4">{{ __('Completion report') }}</h1>
        <form method="get" class="form-inline">
            <label>{{ __('Completed from') }} <input class="form-control" type="date" name="from" value="{{ $filters['from'] ?? '' }}"></label>
            <label>{{ __('Through') }} <input class="form-control" type="date" name="until" value="{{ $filters['until'] ?? '' }}"></label>
            <button class="btn btn-primary">{{ __('Apply') }}</button>
            <button name="csv" value="1" class="btn btn-default"><i class="fa fa-download" aria-hidden="true"></i> {{ __('Export history CSV') }}</button>
        </form>
        <p class="help-block">{{ __('Minutes to close runs from scheduled start to recorded closure. Early closures before start are excluded from the average.') }} · {{ config('app.timezone') }}</p>
        <div class="well well-sm">
            {{ __('Closed notices') }} <strong>{{ $notices->count() }}</strong> ·
            {{ __('Completed tasks') }} <strong>{{ $records->count() - $notices->count() }}</strong> ·
            {{ __('Closed late') }} <strong>{{ $late }}</strong> ·
            {{ __('Average minutes to close') }} <strong>{{ $average === null ? '—' : round($average, 1) }}</strong>
        </div>
        <div class="table-responsive">
            <table class="table table-striped">
                <thead><tr>@foreach ($headings as $heading)<th>{{ __($heading) }}</th>@endforeach</tr></thead>
                <tbody>
                    @forelse ($records as $record)
                        <tr>@foreach ($record as $cell)<td data-label="{{ __($headings[$loop->index]) }}">{{ $cell ?? '—' }}</td>@endforeach</tr>
                    @empty
                        <tr><td colspan="8">{{ __('No completions in this period.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</section>
@endsection
