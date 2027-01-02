@php($todos = $items->get('todo', collect()))
@php($mine = request()->boolean('mine'))
@php($mineLabel = $mine ? __('Show all tasks') : __('My To-Do List'))
@include('maint::list-styles')
<style>
    #maint-todos { container-type:inline-size }
    #maint-todos .form-control { margin-top:4px; font-weight:400 }
    #maint-todos td { vertical-align:middle; overflow-wrap:anywhere }
    #maint-todos th button { padding:0; font-weight:600 }
    #maint-todos th:is([aria-sort="ascending"], [aria-sort="descending"]) button { text-decoration:underline }
    #maint-todos .actions form { display:flex; justify-content:flex-end; gap:5px; margin:0 }
    #maint-todos .actions .btn { display:inline-flex; justify-content:center; align-items:center; min-width:36px; min-height:32px; gap:5px }
    #maint-todos td:first-child { width:25% }
    #maint-todos table { margin-bottom:0 }
    #maint-todos [hidden] { display:none }
    @container (max-width:1020px) {
        #maint-todos .form-control { font-size:16px; min-height:42px }
        #maint-todos .btn { min-height:42px }
        #maint-todos a.btn { display:inline-flex; align-items:center; justify-content:center }
        #maint-todos td .btn { min-width:42px; min-height:42px }
        #maint-todos .table-responsive { overflow:visible; border:0 }
        #maint-todos :is(table,tbody,tr,td) { display:block; width:100% }
        #maint-todos thead { display:block }
        #maint-todos thead tr { display:flex; flex-wrap:wrap; align-items:center; gap:0 10px }
        #maint-todos thead tr::before { content:attr(data-sort); font-weight:600 }
        #maint-todos th { padding:0; border:0 }
        #maint-todos th:last-child, #maint-todos table.single thead { display:none }
        #maint-todos tbody tr { margin:0 0 12px; border:1px solid #8795a766; border-radius:6px; background:transparent }
        #maint-todos tbody td { padding:9px 10px; white-space:normal; text-align:left; border-color:#8795a744 }
        #maint-todos tbody td:first-child { width:100%; background:#337ab712; font-weight:600; border:0 }
        #maint-todos td[data-label] { position:relative; padding-left:36%; min-height:40px }
        #maint-todos td[data-label]::before { content:attr(data-label); position:absolute; left:10px; width:calc(36% - 14px); font-size:13px; font-weight:600 }
        #maint-todos .actions form { flex-wrap:wrap; gap:8px }
    }
</style>
<div id="maint-todos" class="panel-body">
    <div style="display:flex;align-items:center;flex-wrap:wrap;gap:15px;margin-bottom:15px">
        <h1 class="h4" style="margin:0">{{ __($label) }} <span class="badge" id="todo-count" aria-live="polite">{{ $todos->count() }}</span></h1>
        <a class="btn btn-primary btn-sm" href="{{ route('maint.items.todo', ['add' => 1]) }}"
           title="{{ __('Add new to-do') }}" aria-label="{{ __('Add new to-do') }}">
            <i class="fa fa-plus" aria-hidden="true"></i>
        </a>
        <a class="btn btn-sm {{ $mine ? 'btn-primary active' : 'btn-default' }}" href="{{ route('maint.items.todo', $mine ? [] : ['mine' => 1]) }}"
           title="{{ $mineLabel }}" aria-label="{{ $mineLabel }}">
            <i class="fa {{ $mine ? 'fa-users' : 'fa-user' }}" aria-hidden="true"></i>
        </a>
    </div>
    @if (isset($errors) && $errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif
    <div class="maint-counts" role="group" aria-label="{{ __('Filter by priority') }}">
        @foreach (array_reverse(\DRP\Maint\Planning::PRIORITIES, true) as $rank => $name)
            <button type="button" data-priority="{{ $rank }}" aria-pressed="false" @disabled($todos->isEmpty())
                    style="--accent:{{ \DRP\Maint\Planning::PRIORITY_COLORS[$rank] }}">
                <i class="fa fa-flag" style="color:var(--accent)" aria-hidden="true"></i>
                {{ __($name) }}
                <strong>{{ $todos->where('priority', $rank)->count() }}</strong>
            </button>
        @endforeach
    </div>
    @if ($todos->isNotEmpty())
        <details class="maint-filter-box">
            <summary>{{ __('Filters') }} <span class="badge" hidden></span></summary>
            <div class="maint-filters">
                <label for="todo-search">{{ __('Search') }}
                <input id="todo-search" type="search" class="form-control" placeholder="{{ __('Search all tasks') }}"></label>
                <label for="todo-tech">{{ __('Technician') }}
                <select id="todo-tech" class="form-control">
                    <option value="">{{ __('All technicians') }}</option>
                    <option value="none">{{ __('Unassigned') }}</option>
                    @foreach ($technicians->only($todos->pluck('technician_id')->filter()->all()) as $id => $name)
                        <option value="{{ $id }}">{{ $name }}</option>
                    @endforeach
                </select></label>
                <label for="todo-maintenance">{{ __('Maintenance') }}
                <select id="todo-maintenance" class="form-control">
                    <option value="">{{ __('All maintenance') }}</option>
                    <option value="none">{{ __('Standalone') }}</option>
                    @foreach ($notices->only($todos->pluck('parent_id')->filter()->all()) as $notice)
                        <option value="{{ $notice->id }}">{{ $notice->label }}</option>
                    @endforeach
                </select></label>
                <button type="button" class="btn btn-default" id="todo-reset" title="{{ __('Clear') }}"><i class="fa fa-times" aria-hidden="true"></i> {{ __('Clear') }}</button>
            </div>
        </details>
        @php($headings = ['Task', 'Device', 'Technician', 'Maintenance', 'Priority', 'Created'])
        <div class="table-responsive">
            <table class="table table-striped table-hover {{ $todos->count() === 1 ? 'single' : '' }}" aria-label="{{ __('To-Do List') }}">
                <thead>
                    <tr data-sort="{{ __('Sort by') }}">
                        @foreach ($headings as $heading)
                            <th scope="col" aria-sort="{{ $loop->last ? 'descending' : 'none' }}">
                                <button type="button" class="btn btn-link">{{ __($heading) }}
                                    <i class="fa {{ $loop->last ? 'fa-sort-desc' : 'fa-sort' }}" aria-hidden="true"></i>
                                </button>
                            </th>
                        @endforeach
                        <th scope="col" class="text-right">{{ __('Actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($todos as $item)
                        <tr id="todo-{{ $item->id }}" data-parent="{{ $item->parent_id ?? 'none' }}" data-tech="{{ $item->technician_id ?? 'none' }}">
                            <td>
                                <strong>{{ filled($item->title) ? $item->title : __('To-Do').' #'.$item->id }}</strong>
                            </td>
                            <td data-label="{{ __('Device') }}">
                                @if ($item->device_id || isset($item->device_label))
                                    @include('maint::device', ['withCircuits' => true])
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                            </td>
                            <td data-label="{{ __('Technician') }}">{{ $item->technician_id ? $technicians->get($item->technician_id, __('Unavailable')) : __('Unassigned') }}</td>
                            <td data-label="{{ __('Maintenance') }}">
                                @if ($item->parent_id)
                                    @include('maint::todo-parent')
                                @else
                                    <span class="text-muted">{{ __('Standalone') }}</span>
                                @endif
                            </td>
                            <td data-label="{{ __('Priority') }}" data-rank="{{ $item->priority }}">@include('maint::priority')</td>
                            <td data-label="{{ __('Created') }}"><small>{{ $item->created_at }} · <a href="{{ route('maint.audit', ['item' => $item->id]) }}">{{ __('Audit') }}</a></small></td>
                            <td class="actions text-right">
                                <form method="post" action="{{ route('maint.items.complete', $item->id) }}">
                                    @csrf
                                    <a class="btn btn-default btn-xs" href="{{ route('maint.items.todo', ['view' => $item->id] + request()->only('mine')) }}"
                                       title="{{ __('View to-do') }}" aria-label="{{ __('View to-do') }}">
                                        <i class="fa fa-eye" aria-hidden="true"></i>
                                    </a>
                                    <a class="btn btn-default btn-xs" href="{{ route('maint.items.edit', $item->id) }}"
                                       title="{{ __('Edit to-do') }}" aria-label="{{ __('Edit to-do') }}">
                                        <i class="fa fa-pencil" aria-hidden="true"></i>
                                    </a>
                                    <a class="btn btn-danger btn-xs" href="{{ route('maint.items.confirm-delete', $item->id) }}" title="{{ __('Delete') }}" aria-label="{{ __('Delete') }}"><i class="fa fa-trash" aria-hidden="true"></i></a>
                                    <button class="btn btn-success btn-xs" type="submit"><i class="fa fa-check" aria-hidden="true"></i> {{ __('Complete') }}</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
    <p class="text-center text-muted" role="status" @if ($todos->isNotEmpty()) hidden @endif style="margin:16px 0">
        {{ $todos->isEmpty() ? __('No open tasks') : __('No matching tasks') }}
    </p>
</div>
@if ($todos->isNotEmpty())
    @push('scripts')
        <script>
            (() => {
                const panel = document.getElementById('maint-todos');
                @include('maint::list-preferences')
                const search = panel.querySelector('#todo-search');
                const technician = panel.querySelector('#todo-tech');
                const maintenance = panel.querySelector('#todo-maintenance');
                const body = panel.querySelector('tbody');
                const rows = Array.from(body.rows);
                const priorities = panel.querySelectorAll('[data-priority]');
                search.value = preferences.search || '';
                for (const field of [technician, maintenance]) {
                    if ([...field.options].some(option => option.value === preferences[field.id])) field.value = preferences[field.id];
                }
                let priority = [...priorities].some(button => button.dataset.priority === preferences.priority) ? preferences.priority : '';
                const filter = () => {
                    priorities.forEach(button => button.setAttribute('aria-pressed', String(button.dataset.priority === priority)));
                    const active = [search.value.trim(), technician.value, maintenance.value, priority].filter(Boolean).length;
                    const badge = filtersBox.querySelector('.badge');
                    badge.hidden = !active;
                    badge.textContent = active;
                    remember({search:search.value, [technician.id]:technician.value, [maintenance.id]:maintenance.value, priority});
                    const term = search.value.trim().toLocaleLowerCase();
                    for (const row of rows) {
                        const matches = [0, 1, 2, 3].some(i => row.cells[i].textContent.toLocaleLowerCase().includes(term));
                        row.hidden = !matches || (priority && row.cells[4].dataset.rank !== priority) || (technician.value !== '' && row.dataset.tech !== technician.value)
                            || (maintenance.value !== '' && row.dataset.parent !== maintenance.value);
                    }
                    const count = rows.filter(row => !row.hidden).length;
                    panel.querySelector('#todo-count').textContent = count;
                    body.closest('table').classList.toggle('single', count < 2);
                    panel.querySelector('.table-responsive').hidden = count === 0;
                    panel.querySelector('[role="status"]').hidden = count > 0;
                };
                filter();
                if (search.value || technician.value || maintenance.value) filtersBox.open = true;
                priorities.forEach(button => button.addEventListener('click', () => {
                    priority = priority === button.dataset.priority ? '' : button.dataset.priority;
                    filter();
                }));
                search.addEventListener('input', filter);
                maintenance.addEventListener('change', filter);
                technician.addEventListener('change', filter);
                panel.querySelector('#todo-reset').addEventListener('click', () => {
                    priority = search.value = technician.value = maintenance.value = '';
                    filter();
                });
                const columns = panel.querySelectorAll('th[aria-sort]');
                const collator = new Intl.Collator(undefined, {numeric:true, sensitivity:'base'});
                restoreSort(columns, (column, index, savedOrder) => {
                    const order = column.getAttribute('aria-sort');
                    const ranked = rows[0].cells[index].hasAttribute('data-rank');
                    const asc = savedOrder ?? (order === 'descending' || (order === 'none' && !ranked));
                    remember({column:index, ascending:asc});
                    columns.forEach(th => {
                        th.setAttribute('aria-sort', 'none');
                        th.querySelector('i').className = 'fa fa-sort';
                    });
                    column.setAttribute('aria-sort', asc ? 'ascending' : 'descending');
                    column.querySelector('i').className = asc ? 'fa fa-sort-asc' : 'fa fa-sort-desc';
                    const value = row => row.cells[index].textContent.trim();
                    rows.sort((a, b) => {
                        const difference = ranked
                            ? Number(a.cells[index].dataset.rank) - Number(b.cells[index].dataset.rank)
                            : collator.compare(value(a), value(b));
                        return difference * (asc ? 1 : -1);
                    });
                    body.append(...rows);
                });
            })();
        </script>
    @endpush
@endif
