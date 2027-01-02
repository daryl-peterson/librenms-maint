@extends('layouts.librenmsv1')
@section('title', $assignments ? $listLabel : $providerLabel)
@section('content')
<style>
    .maint-directory { container-type:inline-size; }
    @container (max-width:820px) {
        .maint-directory .form-inline { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:8px; width:100%; }
        .maint-directory .form-inline :is(.form-control,.label) { grid-column:1/-1; width:100%; min-width:0; }
        .maint-directory .table-responsive { border:none; overflow:visible; }
        .maint-directory thead { display:none; }
        .maint-directory :is(table,tbody,tr) { display:block; }
        .maint-directory tr { border:1px solid #8886; border-radius:6px; margin-bottom:12px; }
        .maint-directory .table tbody tr td {
            display:flex; flex-wrap:wrap; align-items:center; gap:6px; padding:10px;
            white-space:normal; overflow-wrap:anywhere;
        }
        .maint-directory .table tbody tr td:first-child { border-top:none; font-weight:600; }
        .maint-directory td[data-label]::before { content:attr(data-label); font-weight:600; flex:0 0 35%; }
        .maint-directory td > :is(a,span) { min-width:0; }
        .maint-directory .btn { display:inline-flex; align-items:center; justify-content:center; min-width:44px; min-height:44px; font-size:14px; }
    }
</style>
<section class="panel panel-default maint-directory">
    <div class="panel-heading">@include('maint::navigation', ['current' => $listRoute])</div>
    <div class="panel-body">
        @if (session('maint_directory'))<p class="alert alert-success" role="status">{{ session('maint_directory') }}</p>@endif
        @if (isset($errors) && $errors->any())<p class="alert alert-danger">{{ $errors->first() }}</p>@endif
        @php
            $addLabel = $assignments ? ($power ? __('Add power meter') : __('Add circuit')) : ($power ? __('Add power provider') : __('Add circuit provider'));
            $columns = ($assignments ? ['reference' => $power ? __('Meter ID') : __('Circuit ID'), 'device' => __('Device')] : [])
                + ($power && $assignments ? ['location' => __('Location')] : [])
                + ['provider' => $power ? __('Power provider') : __('Circuit provider'), 'phone' => __('Primary phone')]
                + ($assignments ? ['contract' => __('Contract expiration')] : []);
            $scope = array_filter(array_intersect_key($filters, array_flip(['device', 'provider', 'location'])));
        @endphp
        <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:15px">
            <h1 class="h4" style="margin:0">{{ $assignments ? $listLabel : $providerLabel }} <span class="badge">{{ $total }}</span></h1>
            <a class="btn btn-primary btn-sm" title="{{ $addLabel }}" aria-label="{{ $addLabel }}" href="{{ route($route, ['add' => 1] + $scope) }}"><i class="fa fa-plus" aria-hidden="true"></i></a>
            @php
                $directoryLabel = $assignments ? $providerLabel : $listLabel;
                $directoryIcon = $assignments ? 'fa-building' : ($power ? 'fa-bolt' : 'fa-link');
                $exportLabel = $assignments ? ($power ? __('Export all power meters') : __('Export all circuits')) : __('Export power providers');
                $exportQuery = [($assignments ? ($power ? 'meter' : 'circuit') : 'power_providers') => 'all'];
            @endphp
            <a class="btn btn-default btn-sm" href="{{ route($assignments ? $providerRoute : $listRoute) }}"
               title="{{ $directoryLabel }}" aria-label="{{ $directoryLabel }}">
                <i class="fa {{ $directoryIcon }}" aria-hidden="true"></i>
            </a>
            @if ($assignments || $power)
                <a class="btn btn-default btn-sm" download href="{{ route('maint.resources.export', $exportQuery) }}"
                   title="{{ $exportLabel }}" aria-label="{{ $exportLabel }}">
                    <i class="fa fa-download" aria-hidden="true"></i>
                </a>
            @endif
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
                    @if ($power)
                        <select name="location" class="form-control" aria-label="{{ __('Location') }}">
                            <option value="">{{ __('All locations') }}</option>
                            @foreach ($locations as $id => $name)
                                <option value="{{ $id }}" @selected(($filters['location'] ?? null) == $id)>{{ $name }}</option>
                            @endforeach
                        </select>
                    @endif
                @endif
                <input type="hidden" name="remember" value="1">
                <select name="sort" class="form-control" aria-label="{{ __('Sort by') }}">
                    @foreach ($columns as $key => $caption)
                        <option value="{{ $key }}" @selected($sort === $key)>{{ $caption }}</option>
                    @endforeach
                </select>
                <select name="direction" class="form-control" aria-label="{{ __('Sort direction') }}">
                    <option value="asc">{{ __('Ascending') }}</option>
                    <option value="desc" @selected($descending)>{{ __('Descending') }}</option>
                </select>
                <input type="search" name="search" class="form-control" value="{{ $filters['search'] ?? '' }}" aria-label="{{ __('Search') }}" placeholder="{{ $assignments ? ($power ? __('Meter, device or provider') : __('Circuit, device or provider')) : __('Name, phone or notes') }}">
                <button class="btn btn-primary">{{ __('Search') }}</button>
                <a class="btn btn-default" href="{{ route($route, ['clear' => 1]) }}">{{ __('Clear') }}</a>
            </form>
        </div>
        @if ($assignments && $providers->isEmpty())
            <p><a href="{{ route($providerRoute, ['add' => 1]) }}">{{ ($power ? __('Add a power provider before creating your first meter.') : __('Add a provider before creating your first circuit.')) }}</a></p>
        @endif
        <div class="table-responsive">
            <table class="table table-striped table-hover">
                <thead><tr>
                    @foreach ($columns as $key => $caption)
                        <th scope="col" aria-sort="{{ $sort === $key ? ($descending ? 'descending' : 'ascending') : 'none' }}"><a href="{{ route($route, ['sort' => $key, 'direction' => $sort === $key && !$descending ? 'desc' : 'asc', 'remember' => 1, 'page' => 1] + $filters) }}">{{ $caption }}
                            <i aria-hidden="true" class="fa fa-sort{{ $sort === $key ? ($descending ? '-desc' : '-asc') : '' }}"></i></a></th>
                    @endforeach
                    <th>{{ __('Actions') }}</th>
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
                                <td data-label="{{ $power ? __('Meter ID') : __('Circuit ID') }}"><strong>{{ $row->reference }}</strong>
                                    @if (!empty($row->circuit_role))<span class="label label-info">{{ $row->circuit_role }}</span>@endif
                                    @if (!empty($row->interface_name))<small>{{ $row->interface_name }}</small>@endif</td>
                                <td data-label="{{ __('Device') }}">@include('maint::device', ['item' => $row])
                                    @unless ($row->device_id)<span class="text-muted">{{ __('Unassigned') }}</span>@endunless
                                </td>
                                @if ($power)
                                    <td data-label="{{ __('Location') }}">{{ $row->location_name ?? ($row->location_id ? __('Location unavailable') : __('Unassigned')) }}</td>
                                @endif
                            @endif
                            <td data-label="{{ $power ? __('Power provider') : __('Circuit provider') }}"><a href="{{ route($listRoute, ['provider' => $provider->id]) }}">{{ $provider->name }}</a></td>
                            <td data-label="{{ __('Primary phone') }}"><span>@include('maint::provider-phones', ['firstOnly' => true])</span></td>
                            @if ($assignments)
                                <td data-label="{{ __('Contract expiration') }}">
                                    <span class="{{ $row->contract_expires && $row->contract_expires < now()->toDateString() ? 'text-danger' : '' }}">{{ $row->contract_expires ?: '—' }}</span>
                                </td>
                            @endif
                            <td class="text-nowrap" data-label="{{ __('Actions') }}">
                                <a class="btn btn-default btn-xs" title="{{ $viewLabel }}" aria-label="{{ $viewLabel }}" href="{{ route($route, ['view' => $row->id] + $filters) }}"><i class="fa fa-eye" aria-hidden="true"></i></a>
                                <a class="btn btn-default btn-xs" title="{{ $editLabel }}" aria-label="{{ $editLabel }}" href="{{ route($route, ['edit' => $row->id]) }}"><i class="fa fa-pencil" aria-hidden="true"></i></a>
                                @if ($assignments)
                                    @php($pdfLabel = $power ? __('Download meter PDF') : __('Download circuit PDF'))
                                    <a class="btn btn-default btn-xs" download
                                       href="{{ route('maint.resources.export', [($power ? 'meter' : 'circuit') => $row->id, 'format' => 'pdf']) }}"
                                       title="{{ $pdfLabel }}" aria-label="{{ $pdfLabel }}"><i class="fa fa-file-pdf" aria-hidden="true"></i></a>
                                @endif
                                @unless ($assignments)
                                    <a class="btn btn-default btn-xs" title="{{ ($power ? __('Add power meter') : __('Add circuit')) }}" aria-label="{{ ($power ? __('Add power meter') : __('Add circuit')) }}" href="{{ route($listRoute, ['add' => 1, 'provider' => $row->id]) }}"><i class="fa fa-plus" aria-hidden="true"></i></a>
                                @endunless
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="{{ count($columns) + 1 }}" class="text-muted">{{ $assignments ? ($power ? __('No power meters found.') : __('No circuits found.')) : __('No providers found.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($pages > 1)
            <nav aria-label="{{ __('Directory pages') }}">
                @if ($page > 1)<a class="btn btn-default" href="{{ route($route, ['page' => $page - 1] + $filters) }}"><i class="fa fa-chevron-left"></i> {{ __('Previous') }}</a>@endif
                {{ $page }} / {{ $pages }}
                @if ($page < $pages)<a class="btn btn-default" href="{{ route($route, ['page' => $page + 1] + $filters) }}">{{ __('Next') }} <i class="fa fa-chevron-right"></i></a>@endif
            </nav>
        @endif
    </div>
</section>
@endsection
