<style>
    .maint-counts, .maint-filters { display:grid; gap:10px; margin-bottom:16px }
    .maint-counts { grid-template-columns:repeat(4,minmax(0,1fr)) }
    .maint-counts > div { padding:9px 13px; border:1px solid #8885; border-radius:5px; border-left:3px solid var(--accent) }
    .maint-counts strong { display:block; font-size:20px }
    .maint-filters { grid-template-columns:repeat(auto-fit,minmax(145px,1fr)); align-items:end }
    .maint-filters label { margin:0; min-width:0 }
    .maint-filters .form-control { margin-top:4px; min-width:0; font-weight:400 }
    @media(max-width:700px) { .maint-counts { grid-template-columns:repeat(2,minmax(0,1fr)) } }
</style>
<div class="maint-counts">
    @foreach (['scheduled' => ['Scheduled','calendar','#277bbb'], 'working' => ['In progress','clock-o','#198754'], 'overdue' => ['Overdue','exclamation-circle','#c43131'], 'unpublished' => ['Unpublished','pencil','#b97900']] as $key => [$caption,$icon,$color])
        <div style="--accent:{{ $color }}">
            <i class="fa fa-{{ $icon }}" style="color:var(--accent)" aria-hidden="true"></i>
            {{ __($caption) }}
            <strong>{{ $counts[$key] }}</strong>
        </div>
    @endforeach
</div>
<form class="maint-filters" method="get" action="{{ route('maint.items.notice') }}">
    @if (request()->boolean('mine'))<input type="hidden" name="mine" value="1">@endif
    <label>{{ __('Search') }}<input class="form-control" type="search" name="search" value="{{ $filters['search'] }}" placeholder="{{ __('Search notices') }}"></label>
    <label>{{ __('Device') }}<input class="form-control" name="device" value="{{ $filters['device'] }}" placeholder="{{ __('Device or target') }}"></label>
    <label>{{ __('Technician') }}
        <select name="technician" class="form-control">
            <option value="">{{ __('All technicians') }}</option>
            <option value="none" @selected($filters['technician'] === 'none')>{{ __('Unassigned') }}</option>
            @foreach ($technicians as $id => $name)
                <option value="{{ $id }}" @selected($filters['technician'] === (string) $id)>{{ $name }}</option>
            @endforeach
        </select>
    </label>
    @foreach (['status' => \DRP\Maint\ProgressController::STATES + ['overdue' => 'Overdue'], 'publication' => \DRP\Maint\NoticeList::PUBLICATION] as $field => $options)
        <label>{{ __(ucfirst($field)) }}
            <select name="{{ $field }}" class="form-control">
                <option value="">{{ __('All') }}</option>
                @foreach ($options as $key => $text)
                    <option value="{{ $key }}" @selected($filters[$field] === $key)>{{ __($text) }}</option>
                @endforeach
            </select>
        </label>
    @endforeach
    @foreach (['from' => 'From', 'until' => 'Through'] as $key => $caption)
        <label>{{ __($caption) }}<input type="date" name="{{ $key }}" class="form-control" value="{{ $filters[$key] }}"></label>
    @endforeach
    <div>
        <button class="btn btn-primary" title="{{ __('Apply filters') }}"><i class="fa fa-filter" aria-hidden="true"></i> {{ __('Apply') }}</button>
        <a class="btn btn-default" href="{{ route('maint.items.notice', request()->only('mine')) }}" title="{{ __('Clear filters') }}">{{ __('Clear') }}</a>
    </div>
</form>
