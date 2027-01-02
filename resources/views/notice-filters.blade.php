@include('maint::list-styles')
<div class="maint-counts">
    @foreach (['scheduled' => ['Scheduled','calendar','#277bbb'], 'working' => ['In progress','clock-o','#198754'], 'overdue' => ['Overdue','exclamation-circle','#c43131'], 'unpublished' => ['Unpublished','pencil','#b97900']] as $key => [$caption,$icon,$color])
        <div style="--accent:{{ $color }}">
            <i class="fa fa-{{ $icon }}" style="color:var(--accent)" aria-hidden="true"></i>
            {{ __($caption) }}
            <strong>{{ $counts[$key] }}</strong>
        </div>
    @endforeach
</div>
@php($filterCount = count(array_filter($filters, 'strlen')))
<details class="maint-filter-box" @if ($filterCount) open @endif>
    <summary>{{ __('Filters') }} @if ($filterCount)<span class="badge">{{ $filterCount }}</span>@endif</summary>
    <form class="maint-filters" method="get" action="{{ route('maint.items.notice') }}">
        <input type="hidden" name="remember" value="1">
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
            <a class="btn btn-default" href="{{ route('maint.items.notice', ['clear' => 1] + request()->only('mine')) }}" title="{{ __('Clear filters') }}">{{ __('Clear') }}</a>
        </div>
    </form>
</details>
