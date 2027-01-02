@php
    $notices = $matches;
    $mine = request()->boolean('mine');
    $mineLabel = $mine ? __('Show all maintenance') : __('My Maintenance');
@endphp
<style>
    #maint-notices { container-type:inline-size }
    #maint-notices .notice-list > tbody > tr > td { vertical-align:middle; overflow-wrap:anywhere }
    #maint-notices .notice-list > tbody + tbody { border-top:0 }
    #maint-notices .notice-title { min-width:180px; max-width:360px; white-space:normal }
    #maint-notices .notice-actions .btn { display:inline-flex; align-items:center; justify-content:center; width:36px; height:32px }
    #maint-notices .notice-list th button { padding:0; font-weight:600 }
    #maint-notices .notice-list th[aria-sort]:not([aria-sort="none"]) button { text-decoration:underline }
    @container (max-width:1020px) {
        #maint-notices .table-responsive { border:0; overflow:visible }
        #maint-notices .btn { min-width:42px; min-height:42px; max-width:100%; white-space:normal }
        #maint-notices a.btn { display:inline-flex; align-items:center; justify-content:center }
        #maint-notices .form-control { font-size:16px; min-height:42px; max-width:100% }
        #maint-notices .notice-list, #maint-notices .notice-list > :is(thead,tbody),
        #maint-notices .notice-list > tbody > tr, #maint-notices .notice-list > tbody > tr > td { display:block; width:100%; white-space:normal }
        #maint-notices .notice-list > thead > tr { display:flex; flex-wrap:wrap; align-items:center; gap:0 10px }
        #maint-notices .notice-list > thead > tr::before { content:attr(data-sort); font-weight:600 }
        #maint-notices .notice-list th { padding:0; border:0 }
        #maint-notices .notice-list th:last-child { display:none }
        #maint-notices .notice-list > tbody[data-notice] { margin-bottom:12px; border:1px solid #8795a766; border-radius:6px }
        #maint-notices .notice-list .notice-title { min-width:0; max-width:none; background:#337ab712; border:0 }
        #maint-notices .notice-list td[data-label] { position:relative; padding-left:36%; min-height:40px }
        #maint-notices .notice-list td[data-label]::before { content:attr(data-label); position:absolute; left:10px; width:calc(36% - 14px); font-size:13px; font-weight:600 }
        #maint-notices .notice-list > tbody > tr > td.notice-actions { display:flex; justify-content:flex-end; gap:8px }
        #maint-notices .notice-list .panel-body { padding:10px }
        #maint-notices summary { padding-block:10px }
        #maint-notices .maint-counts { grid-template-columns:repeat(2,minmax(0,1fr)); overflow-wrap:anywhere }
    }
</style>
<div id="maint-notices" class="panel-body">
    <div style="display:flex;align-items:center;flex-wrap:wrap;gap:15px;margin-bottom:15px">
        <h1 class="h4" style="margin:0">{{ __($label) }} <span class="badge">{{ $notices->count() }}</span></h1>
        <a class="btn btn-primary btn-sm" href="{{ route('maint.items.notice', ['add' => 1]) }}"
           title="{{ __('Add new notice') }}" aria-label="{{ __('Add new notice') }}">
            <i class="fa fa-plus" aria-hidden="true"></i>
        </a>
        <a class="btn btn-default btn-sm" href="{{ route('maint.items.import') }}"
           title="{{ __('Import LibreNMS schedule') }}" aria-label="{{ __('Import LibreNMS schedule') }}">
            <i class="fa fa-download" aria-hidden="true"></i>
        </a>
        <a class="btn btn-sm {{ $mine ? 'btn-primary active' : 'btn-default' }}" href="{{ route('maint.items.notice', request()->except('mine') + ($mine ? [] : ['mine' => 1])) }}"
           title="{{ $mineLabel }}" aria-label="{{ $mineLabel }}">
            <i class="fa {{ $mine ? 'fa-users' : 'fa-user' }}" aria-hidden="true"></i>
        </a>
        <a style="margin-left:auto" href="{{ route('maint.public') }}" target="_blank" rel="noopener">{{ __('Public status page') }} ↗</a>
    </div>
    @if (session('maint_notice_saved'))
        <div class="alert alert-success" role="status">{{ session('maint_notice_saved') }}</div>
    @endif
    @if (isset($errors) && $errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif
    @include('maint::notice-filters')
    <div class="table-responsive">
        <table class="table table-hover notice-list" aria-label="{{ __($label) }}">
            <thead>
                <tr data-sort="{{ __('Sort by') }}">
                    @foreach (['Notice', 'Device', 'Start', 'Stop', 'Technician', 'Status', 'Publication', 'Actions'] as $heading)
                        @if ($loop->last)
                            <th scope="col">{{ __($heading) }}</th>
                        @else
                            <th scope="col" aria-sort="none"><button type="button" class="btn btn-link">{{ __($heading) }} <i class="fa fa-sort" aria-hidden="true"></i></button></th>
                        @endif
                    @endforeach
                </tr>
            </thead>
                @forelse ($notices as $item)
                    @php
                        $open = (string) old('notice_id') === (string) $item->id;
                        $overdue = \DRP\Maint\ProgressController::overdue($item);
                        $state = $item->state;
                        $color = $overdue ? 'danger' : match ($state) {
                            'working' => 'primary', 'checking' => 'success', 'scheduled' => 'info',
                            'delayed' => 'warning', default => 'default',
                        };
                    @endphp
                <tbody data-notice>
                    <tr id="notice-{{ $item->id }}" @class(['active' => $loop->even])>
                        <td class="notice-title" data-value="{{ $item->title }}">
                            <button class="btn btn-default btn-xs" type="button" data-toggle="collapse" data-target="#details-{{ $item->id }}"
                                    aria-controls="details-{{ $item->id }}" aria-expanded="{{ $open ? 'true' : 'false' }}">
                                #{{ $item->id }} {{ __('Details') }} <span class="caret"></span>
                            </button>
                            <strong>{{ $item->title }}</strong>
                            @if ($item->service || $item->area)
                                <div class="text-muted">{{ implode(' · ', array_filter([$item->service, $item->area])) }}</div>
                            @endif
                            @if ($item->reminder)
                                <div class="text-warning">{{ $item->reminder }}</div>
                            @endif
                            @if (($item->expiring ?? false) || count($item->conflicts ?? []))
                                <div class="text-danger">{{ __('Check schedule coverage in Details') }}</div>
                            @endif
                        </td>
                        <td data-label="{{ __('Device') }}">@include('maint::device', ['withCircuits' => true])</td>
                        <td data-label="{{ __('Start') }}">{{ $item->starts_at ?? '—' }}</td>
                        <td data-label="{{ __('Stop') }}">{{ $item->ends_at ?? '—' }}</td>
                        <td data-label="{{ __('Technician') }}">{{ $item->technician_id ? $technicians->get($item->technician_id, __('Unavailable')) : __('Unassigned') }}</td>
                        <td data-label="{{ __('Status') }}">
                            <a class="label label-{{ $color }}" style="display:inline-block;padding:7px 10px" href="{{ route('maint.items.edit', $item->id) }}" title="{{ __('Edit notice') }}">
                                {{ $overdue ? __('Overdue') : __(\DRP\Maint\ProgressController::LABELS[$state] ?? 'Internal') }}
                            </a>
                        </td>
                        <td data-label="{{ __('Publication') }}">
                            <span class="label label-{{ ['published' => 'success', 'internal' => 'default', 'draft' => 'warning'][$item->publication] }}">{{ __(\DRP\Maint\NoticeList::PUBLICATION[$item->publication]) }}</span>
                            @if ($item->review && !$item->published)
                                <div><small>{{ __('Review') }} · {{ __(ucfirst($item->review)) }}</small></div>
                            @endif
                            @if ($item->published)
                                <div class="text-muted"><small>{{ __('Last customer update') }}<br>{{ $item->latest->created_at }}</small></div>
                            @endif
                        </td>
                        <td class="notice-actions text-nowrap">
                            <a class="btn btn-default btn-xs" href="{{ route('maint.items.edit', $item->id) }}"
                               title="{{ __('Edit notice') }}" aria-label="{{ __('Edit notice') }}">
                                <i class="fa fa-pencil" aria-hidden="true"></i>
                            </a>
                            @include('maint::duplicate')
                            <a class="btn btn-primary btn-xs" href="{{ route('maint.progress.show', $item->id) }}" title="{{ __('Progress') }}" aria-label="{{ __('Progress') }}"><i class="fa fa-tasks" aria-hidden="true"></i></a>
                        </td>
                    </tr>
                    <tr>
                        <td colspan="8" style="padding:0;border:0">
                            <div id="details-{{ $item->id }}" class="collapse {{ $open ? 'in' : '' }}">
                                <div class="panel-body">
                                    @include('maint::plan')
                                    @include('maint::item-details', ['manage' => true])
                                </div>
                            </div>
                        </td>
                    </tr>
                </tbody>
                @empty
                    <tbody><tr><td colspan="8" class="text-muted">{{ $items->get('notice', collect())->isEmpty() ? __('No active notices') : __('No matching notices') }}</td></tr></tbody>
                @endforelse
        </table>
    </div>
    <small class="text-muted">{{ __('All times in') }} {{ config('app.timezone') }}</small>
</div>

@push('scripts')
<script>
(() => {
    const table = document.querySelector('#maint-notices .notice-list');
    @include('maint::list-preferences')
    const columns = table.querySelectorAll('th[aria-sort]');
    const groups = Array.from(table.tBodies);
    const collator = new Intl.Collator(undefined, {numeric:true, sensitivity:'base'});
    restoreSort(columns, (column, index, savedOrder) => {
        if (groups.length < 2) return;
        const ascending = savedOrder ?? (column.getAttribute('aria-sort') !== 'ascending');
        remember({column:index, ascending});
        columns.forEach(th => {
            th.setAttribute('aria-sort', 'none');
            th.querySelector('i').className = 'fa fa-sort';
        });
        column.setAttribute('aria-sort', ascending ? 'ascending' : 'descending');
        column.querySelector('i').className = ascending ? 'fa fa-sort-asc' : 'fa fa-sort-desc';
        const value = group => {
            const cell = group.rows[0].cells[index];
            return cell.dataset.value ?? cell.textContent.trim();
        };
        groups.sort((a, b) => collator.compare(value(a), value(b)) * (ascending ? 1 : -1));
        groups.forEach((group, i) => group.rows[0].classList.toggle('active', i % 2 === 1));
        table.append(...groups);
    });
})();
</script>
@endpush
