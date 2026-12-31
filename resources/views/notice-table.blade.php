@php
    $notices = $items->get('notice', collect());
@endphp
<div class="panel-body">
    <div style="display:flex;align-items:center;flex-wrap:wrap;gap:15px;margin-bottom:15px">
        <h1 class="h4" style="margin:0">{{ __($label) }} <span class="badge">{{ $notices->count() }}</span></h1>
        <a class="btn btn-primary btn-sm" href="{{ route('maint.items.notice', ['add' => 1]) }}"
           title="{{ __('Add new notice') }}" aria-label="{{ __('Add new notice') }}">
            <i class="fa fa-plus" aria-hidden="true"></i>
        </a>
        <a href="{{ route('maint.items.import') }}">{{ __('Import LibreNMS schedule') }}</a>
        <a href="{{ route('maint.items.notice', request()->boolean('mine') ? [] : ['mine' => 1]) }}">{{ request()->boolean('mine') ? __('Show all') : __('My Maintenance') }}</a>
        <a style="margin-left:auto" href="{{ route('maint.public') }}" target="_blank" rel="noopener">{{ __('Public status page') }} ↗</a>
    </div>
    @if (isset($errors) && $errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif
    <div class="table-responsive">
        <table class="table table-hover" aria-label="{{ __($label) }}">
            <thead>
                <tr>
                    @foreach (['Notice', 'Device', 'Start', 'Stop', 'Technician', 'Status', 'Actions'] as $heading)
                        <th scope="col">{{ __($heading) }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @forelse ($notices as $item)
                    @php
                        $open = (string) old('notice_id') === (string) $item->id;
                        $overdue = \DRP\Maint\ProgressController::overdue($item);
                        $state = $item->latest->status ?? 'internal';
                        $color = $overdue ? 'danger' : match ($state) {
                            'working' => 'primary', 'checking' => 'success', 'scheduled' => 'info',
                            'delayed' => 'warning', default => 'default',
                        };
                    @endphp
                    <tr id="notice-{{ $item->id }}" @class(['active' => $loop->even])>
                        <td style="min-width:180px;max-width:360px;white-space:normal;overflow-wrap:anywhere">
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
                        <td>@include('maint::device')</td>
                        <td>{{ $item->starts_at ?? '—' }}</td>
                        <td>{{ $item->ends_at ?? '—' }}</td>
                        <td>{{ $item->technician_id ? $technicians->get($item->technician_id, __('Unavailable')) : __('Unassigned') }}</td>
                        <td>
                            <a class="label label-{{ $color }}" style="display:inline-block;padding:7px 10px" href="{{ route('maint.items.edit', $item->id) }}" title="{{ __('Edit notice') }}">
                                {{ $overdue ? __('Overdue') : __(\DRP\Maint\ProgressController::LABELS[$state] ?? 'Internal') }}
                            </a>
                            @if ($item->published)
                                <div><small>{{ __('Public') }}</small></div>
                            @endif
                        </td>
                        <td class="text-nowrap">
                            <a class="btn btn-default btn-xs" href="{{ route('maint.items.edit', $item->id) }}"
                               title="{{ __('Edit notice') }}" aria-label="{{ __('Edit notice') }}">
                                <i class="fa fa-pencil" aria-hidden="true"></i>
                            </a>
                            <a class="btn btn-primary btn-xs" href="{{ route('maint.progress.show', $item->id) }}">{{ __('Progress') }}</a>
                        </td>
                    </tr>
                    <tr>
                        <td colspan="7" style="padding:0;border:0">
                            <div id="details-{{ $item->id }}" class="collapse {{ $open ? 'in' : '' }}">
                                <div class="panel-body">
                                    @include('maint::item-details', ['manage' => true])
                                </div>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-muted">{{ __('No active notices') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <small class="text-muted">{{ __('All times in') }} {{ config('app.timezone') }}</small>
</div>
