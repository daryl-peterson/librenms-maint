@php($todos = $items->get('todo', collect()))
<style>
    #maint-todos .filters { display:flex; gap:10px; flex-wrap:wrap; align-items:center; margin-bottom:12px }
    #maint-todos .filters label { margin:0 }
    #maint-todos .filters .form-control { width:215px; max-width:100% }
    #maint-todos td { vertical-align:middle; overflow-wrap:anywhere; min-width:135px }
    #maint-todos .task { white-space:pre-wrap; min-width:220px }
    #maint-todos th button { padding:0; font-weight:600 }
    #maint-todos .actions { white-space:nowrap }
</style>
<div id="maint-todos" class="panel-body">
    <div style="display:flex;align-items:center;flex-wrap:wrap;gap:15px;margin-bottom:15px">
        <h1 class="h4" style="margin:0">{{ __($label) }} <span class="badge">{{ $todos->count() }}</span></h1>
        <a class="btn btn-primary btn-sm" href="{{ route('maint.items.todo', ['add' => 1]) }}"
           title="{{ __('Add new to-do') }}" aria-label="{{ __('Add new to-do') }}">
            <i class="fa fa-plus" aria-hidden="true"></i>
        </a>
        <a href="{{ route('maint.items.todo', request()->boolean('mine') ? [] : ['mine' => 1]) }}">{{ request()->boolean('mine') ? __('Show all') : __('My To-Dos') }}</a>
    </div>
    @if (isset($errors) && $errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif
    @if ($todos->isNotEmpty())
        <div class="filters">
            <label for="todo-search">{{ __('Search') }}</label>
            <input id="todo-search" type="search" class="form-control" placeholder="{{ __('Search all tasks') }}">
            <label for="todo-tech">{{ __('Technician') }}</label>
            <select id="todo-tech" class="form-control">
                <option value="">{{ __('All technicians') }}</option>
                <option value="none">{{ __('Unassigned') }}</option>
                @foreach ($technicians->only($todos->pluck('technician_id')->filter()->all()) as $id => $name)
                    <option value="{{ $id }}">{{ $name }}</option>
                @endforeach
            </select>
            <label for="todo-maintenance">{{ __('Maintenance') }}</label>
            <select id="todo-maintenance" class="form-control">
                <option value="">{{ __('All maintenance') }}</option>
                <option value="none">{{ __('Standalone') }}</option>
                @foreach ($notices->only($todos->pluck('parent_id')->filter()->all()) as $notice)
                    <option value="{{ $notice->id }}">{{ $notice->label }}</option>
                @endforeach
            </select>
            <button type="button" class="btn btn-default" id="todo-reset" title="{{ __('Clear') }}"><i class="fa fa-times" aria-hidden="true"></i> {{ __('Clear') }}</button>
        </div>
    @endif
    <div class="table-responsive">
        <table class="table table-striped table-hover" style="margin-bottom:0" aria-label="{{ __('Open to-dos') }}">
            <thead>
                <tr>
                    @foreach (['To-do', 'Device', 'Technician', 'Maintenance', 'Priority', 'Created'] as $heading)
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
                        <td style="width:25%">
                            <div class="task">{{ $item->message }}</div>
                        </td>
                        <td>
                            @if ($item->device_id || isset($item->device_label))
                                @include('maint::device', ['withCircuits' => true])
                            @else
                                <span class="text-muted">—</span>
                            @endif
                        </td>
                        <td>{{ $item->technician_id ? $technicians->get($item->technician_id, __('Unavailable')) : __('Unassigned') }}</td>
                        <td style="width:19%">
                            @if ($item->parent_id)
                                @include('maint::todo-parent')
                            @else
                                <span class="text-muted">{{ __('Standalone') }}</span>
                            @endif
                        </td>
                        <td data-rank="{{ $item->priority }}">@include('maint::priority')</td>
                        <td><small>{{ $item->created_at }} · <a href="{{ route('maint.audit', ['item' => $item->id]) }}">{{ __('Audit') }}</a></small></td>
                        <td class="actions text-right">
                            <form method="post" action="{{ route('maint.items.complete', $item->id) }}">
                                @csrf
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
    <p class="text-center text-muted" role="status" @if ($todos->isNotEmpty()) hidden @endif style="margin:16px 0">
        {{ $todos->isEmpty() ? __('No open to-dos') : __('No matching to-dos') }}
    </p>
</div>
@if ($todos->isNotEmpty())
    @push('scripts')
        <script>
            (() => {
                const panel = document.getElementById('maint-todos');
                const search = panel.querySelector('#todo-search');
                const technician = panel.querySelector('#todo-tech');
                const maintenance = panel.querySelector('#todo-maintenance');
                const body = panel.querySelector('tbody');
                const rows = Array.from(body.rows);
                const filter = () => {
                    const term = search.value.trim().toLocaleLowerCase();
                    for (const row of rows) {
                        const matches = [0, 1, 2, 3].some(i => row.cells[i].textContent.toLocaleLowerCase().includes(term));
                        row.hidden = !matches || (technician.value !== '' && row.dataset.tech !== technician.value)
                            || (maintenance.value !== '' && row.dataset.parent !== maintenance.value);
                    }
                    panel.querySelector('[role="status"]').hidden = rows.some(row => !row.hidden);
                };
                search.addEventListener('input', filter);
                maintenance.addEventListener('change', filter);
                technician.addEventListener('change', filter);
                panel.querySelector('#todo-reset').addEventListener('click', () => {
                    search.value = technician.value = maintenance.value = '';
                    filter();
                });
                const columns = panel.querySelectorAll('th[aria-sort]');
                const collator = new Intl.Collator(undefined, {numeric:true, sensitivity:'base'});
                columns.forEach((column, index) => column.querySelector('button').addEventListener('click', () => {
                    const order = column.getAttribute('aria-sort');
                    const ranked = rows[0].cells[index].hasAttribute('data-rank');
                    const asc = order === 'descending' || (order === 'none' && !ranked);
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
                }));
            })();
        </script>
    @endpush
@endif
