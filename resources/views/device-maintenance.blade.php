<div class="row" style="display:flex; flex-wrap:wrap; overflow-wrap:anywhere">
    @foreach (['notice' => __('Maintenance notices'), 'todo' => __('Open To-Do')] as $kind => $title)
        <div class="col-xs-12 col-md-6">
            <section class="panel panel-default">
                <div class="panel-heading">
                    <a class="btn btn-primary btn-xs pull-right" href="{{ route('maint.items.'.$kind, ['add' => 1, 'device' => $device->device_id]) }}"
                       title="{{ $kind === 'notice' ? __('Add maintenance notice') : __('Add to-do') }}">
                        <i class="fa fa-plus" aria-hidden="true"></i> {{ __('Add') }}
                    </a>
                    <strong>{{ $title }}</strong> <span class="badge">{{ $items->get($kind, collect())->count() }}</span>
                </div>
                <ul class="list-group">
                    @forelse ($items->get($kind, []) as $item)
                        <li class="list-group-item">
                            <a href="{{ $kind === 'notice' ? route('maint.progress.show', $item->id) : route('maint.items.todo', ['view' => $item->id]) }}">{{ $item->title ?: $item->message }}</a>
                            @if ($kind === 'notice')
                                <div>{{ $item->starts_at }} – {{ $item->ends_at }}</div>
                                @if (\DRP\Maint\ProgressController::overdue($item))
                                    <span class="label label-danger">{{ __('Overdue') }}</span>
                                @endif
                            @else
                                @include('maint::priority')
                            @endif
                        </li>
                    @empty
                        <li class="list-group-item text-muted">{{ $kind === 'notice' ? __('No open notices') : __('No open tasks') }}</li>
                    @endforelse
                </ul>
            </section>
        </div>
    @endforeach
    @foreach ($resources as $type => $section)
        @php($route = $type === 'power' ? 'maint.power' : 'maint.circuits')
        <div class="col-xs-12 col-md-6">
            <section class="panel panel-default">
                <div class="panel-heading">
                    <a href="{{ route($route, ['device' => $device->device_id]) }}"><strong>{{ $type === 'power' ? __('Power meters') : __('Circuits') }}</strong></a>
                    <span class="badge">{{ $section['records']->count() }}</span>
                </div>
                <ul class="list-group">
                    @forelse ($section['records'] as $record)
                        @php($provider = $section['providers']->get($record->provider_id))
                        <li class="list-group-item">
                            <strong><a href="{{ route($route, ['view' => $record->id]) }}">{{ $record->reference }}</a></strong>
                            @if (!empty($record->location_name)) · {{ $record->location_name }} @endif
                            @if (!empty($record->interface_name)) · {{ $record->interface_name }} @endif
                            @if ($provider)
                                <div><a href="{{ route($route === 'maint.power' ? 'maint.power-providers' : 'maint.circuit-providers', ['view' => $provider->id]) }}">{{ $provider->name }}</a></div>
                                @include('maint::provider-phones')
                            @endif
                        </li>
                    @empty
                        <li class="list-group-item text-muted">{{ __('No assignments') }}</li>
                    @endforelse
                </ul>
            </section>
        </div>
    @endforeach
</div>
<small class="text-muted">{{ __('All times in :zone', ['zone' => config('app.timezone')]) }}</small>
