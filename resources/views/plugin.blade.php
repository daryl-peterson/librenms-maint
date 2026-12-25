<div class="container-fluid">
    <section class="panel panel-default">
        <div class="panel-heading">@include('maint::navigation')</div>
        <div class="panel-body">
            <span class="pull-right text-muted">Daryl Peterson · v{{ \DRP\Maint\PluginProvider::VERSION }}</span>
            {{ __('Post maintenance notices and track unfinished work here.') }}
        </div>
    </section>
    @if ($databaseStatus !== \DRP\Maint\MaintenanceDatabase::Ready)
        <div class="alert alert-warning">{{ __($databaseStatus->value) }}
            <a class="alert-link" href="{{ route('plugin.settings', ['plugin' => \DRP\Maint\PluginProvider::NAME]) }}">{{ __('Open Database Settings') }}</a>
        </div>
    @else
        @if (isset($errors) && $errors->any())
            <div class="alert alert-danger">{{ $errors->first() }}</div>
        @endif
        <div class="row">
            @foreach (['notice' => 'Maintenance notices', 'todo' => 'Open to-dos'] as $kind => $label)
                <div class="col-md-6">
                    <section class="panel panel-default">
                        <div class="panel-heading"><h2 class="panel-title">{{ __($label) }}
                            <span class="badge">{{ count($items->get($kind, [])) }}</span>
                        </h2></div>
                        <form class="panel-body" method="post" action="{{ route('maint.items.store') }}">
                            @csrf
                            <input type="hidden" name="kind" value="{{ $kind }}">
                            @if ($kind === 'todo')
                                <div class="form-group">
                                    <label for="maint-device">{{ __('Device (optional)') }}</label>
                                    <select id="maint-device" name="device_id" class="form-control"><option></option></select>
                                </div>
                                <script>
                                    document.addEventListener('DOMContentLoaded', function () {
                                        init_select2('#maint-device', 'device', {}, null, @js(__('Search devices')), {width: '100%'});
                                    });
                                </script>
                            @endif
                            <label class="sr-only" for="maint-{{ $kind }}">{{ __($label) }}</label>
                            <textarea class="form-control" rows="3" id="maint-{{ $kind }}" name="message" maxlength="4000" required>{{ old('kind') === $kind ? old('message') : '' }}</textarea>
                            <button type="submit" class="btn btn-primary btn-sm" style="margin-top:8px">{{ $kind === 'notice' ? __('Post notice') : __('Add to-do') }}</button>
                        </form>
                        <ul class="list-group">
                            @forelse ($items->get($kind, []) as $item)
                                <li class="list-group-item">
                                    @if ($kind === 'todo' && $item->device_id)
                                        @if ($devices->has($item->device_id))
                                            <a href="{{ route('device.overview', ['device' => $item->device_id]) }}">{{ $devices->get($item->device_id) }}</a>
                                        @else
                                            <small class="text-muted">{{ __('Device unavailable') }}</small>
                                        @endif
                                    @endif
                                    <p style="white-space:pre-wrap;overflow-wrap:anywhere">{{ $item->message }}</p>
                                    <form method="post" action="{{ route('maint.items.complete', $item->id) }}">
                                        @csrf
                                        <small class="text-muted">{{ $item->created_at }}</small>
                                        <button class="btn btn-default btn-xs" type="submit">{{ $kind === 'notice' ? __('Close notice') : __('Mark complete') }}</button>
                                    </form>
                                </li>
                            @empty
                                <li class="list-group-item text-muted">{{ $kind === 'notice' ? __('No active notices') : __('No open to-dos') }}</li>
                            @endforelse
                        </ul>
                    </section>
                </div>
            @endforeach
        </div>
    @endif
</div>
