@extends('layouts.librenmsv1')
@section('title', $assignments ? $listLabel : $providerLabel)
@section('content')
<section class="panel panel-default">
    <div class="panel-heading">@include('maint::navigation', ['current' => $listRoute])</div>
    <div class="panel-body">
        @if (session('maint_directory'))<p class="alert alert-success" role="status">{{ session('maint_directory') }}</p>@endif
        @if (isset($errors) && $errors->any())<p class="alert alert-danger">{{ $errors->first() }}</p>@endif
        @php
            $addLabel = $assignments ? ($power ? __('Add power meter') : __('Add circuit')) : ($power ? __('Add power provider') : __('Add circuit provider'));
            $scope = array_filter(array_intersect_key($filters, array_flip(['device', 'provider'])));
        @endphp
        <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:15px">
            <h1 class="h4" style="margin:0">{{ $assignments ? $listLabel : $providerLabel }} <span class="badge">{{ $rows->count() }}</span></h1>
            <a class="btn btn-primary btn-sm" title="{{ $addLabel }}" aria-label="{{ $addLabel }}" href="{{ route($route, ['add' => 1] + $scope) }}"><i class="fa fa-plus" aria-hidden="true"></i></a>
            <a href="{{ route($assignments ? $providerRoute : $listRoute) }}">{{ $assignments ? $providerLabel : $listLabel }}</a>
            <form method="get" class="form-inline" style="margin-left:auto">
                @if ($assignments)
                    @if (!empty($filters['device']))
                        <input type="hidden" name="device" value="{{ $filters['device'] }}">
                        <span class="label label-info">{{ $filterDevice->hostname ?? __('Device unavailable') }}</span>
                    @endif
                    <select name="provider" class="form-control" aria-label="{{ ($power ? __('Power provider') : __('Circuit provider')) }}">
                        <option value="">{{ __('All providers') }}</option>
                        @foreach ($providers as $provider)
                            <option value="{{ $provider->id }}" @selected(($filters['provider'] ?? null) == $provider->id)>{{ $provider->name }}</option>
                        @endforeach
                    </select>
                @endif
                <input type="search" name="search" class="form-control" value="{{ $filters['search'] ?? '' }}" aria-label="{{ __('Search') }}" placeholder="{{ $assignments ? ($power ? __('Meter, device or provider') : __('Circuit, device or provider')) : __('Name, phone or notes') }}">
                <button class="btn btn-primary">{{ __('Search') }}</button>
                <a class="btn btn-default" href="{{ route($route) }}">{{ __('Clear') }}</a>
            </form>
        </div>
        @if ($assignments && $providers->isEmpty())
            <p><a href="{{ route($providerRoute, ['add' => 1]) }}">{{ ($power ? __('Add a power provider before creating your first meter.') : __('Add a provider before creating your first circuit.')) }}</a></p>
        @endif
        <div class="table-responsive">
            <table class="table table-striped table-hover">
                <thead><tr>
                    @if ($assignments)<th>{{ ($power ? __('Meter ID') : __('Circuit ID')) }}</th><th>{{ __('Device') }}</th>@endif
                    <th>{{ ($power ? __('Power provider') : __('Circuit provider')) }}</th><th>{{ __('Phone numbers') }}</th><th>{{ __('Actions') }}</th>
                </tr></thead>
                <tbody>
                    @forelse ($rows as $row)
                        @php
                            $provider = $assignments ? $providers->get($row->provider_id) : $row;
                            $viewLabel = $assignments ? ($power ? __('View power meter') : __('View circuit')) : __('View provider');
                            $editLabel = $assignments ? ($power ? __('Edit power meter') : __('Edit circuit')) : ($power ? __('Edit power provider') : __('Edit circuit provider'));
                        @endphp
                        <tr>
                            @if ($assignments)
                                <td><strong>{{ $row->reference }}</strong></td>
                                <td>@include('maint::device', ['item' => $row])
                                    @unless ($row->device_id)<span class="text-muted">{{ __('Unassigned') }}</span>@endunless
                                </td>
                            @endif
                            <td><a href="{{ route($listRoute, ['provider' => $provider->id]) }}">{{ $provider->name }}</a></td>
                            <td style="white-space:pre-line">{{ $provider->phones ?: '—' }}</td>
                            <td class="text-nowrap">
                                <a class="btn btn-default btn-xs" title="{{ $viewLabel }}" aria-label="{{ $viewLabel }}" href="{{ route($route, ['view' => $row->id] + $filters) }}"><i class="fa fa-eye" aria-hidden="true"></i></a>
                                <a class="btn btn-default btn-xs" title="{{ $editLabel }}" aria-label="{{ $editLabel }}" href="{{ route($route, ['edit' => $row->id]) }}"><i class="fa fa-pencil" aria-hidden="true"></i></a>
                                @unless ($assignments)
                                    <a class="btn btn-default btn-xs" title="{{ ($power ? __('Add power meter') : __('Add circuit')) }}" aria-label="{{ ($power ? __('Add power meter') : __('Add circuit')) }}" href="{{ route($listRoute, ['add' => 1, 'provider' => $row->id]) }}"><i class="fa fa-plus" aria-hidden="true"></i></a>
                                @endunless
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="{{ $assignments ? 5 : 3 }}" class="text-muted">{{ $assignments ? ($power ? __('No power meters found.') : __('No circuits found.')) : __('No providers found.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</section>
@endsection
