<div class="container-fluid">
    <div class="row">
        <div class="col-xs-12 col-lg-6">
            <section class="panel panel-default">
                <div class="panel-heading">@include('maint::navigation', ['current' => 'plugin.page'])</div>
                @include('maint::author')
            </section>
        </div>
    </div>
    @if ($databaseStatus !== \DRP\Maint\MaintenanceDatabase::Ready)
        <div class="alert alert-warning">{{ __($databaseStatus->value) }}
            <a class="alert-link" href="{{ route('plugin.settings', ['plugin' => \DRP\Maint\PluginProvider::NAME]) }}">{{ __('Open Database Settings') }}</a>
        </div>
    @else
        @if (isset($errors) && $errors->any())
            <div class="alert alert-danger">{{ $errors->first() }}</div>
        @endif
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                for (const kind of ['notice', 'todo']) {
                    init_select2('#maint-' + kind + '-device', 'device', {}, null, @js(__('Search devices')), {width: '100%'});
                }
            });
        </script>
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
                            <div class="form-group">
                                <label for="maint-{{ $kind }}-device">{{ __('Device (optional)') }}</label>
                                <select id="maint-{{ $kind }}-device" name="device_id" class="form-control"><option></option></select>
                            </div>
                            <label class="sr-only" for="maint-{{ $kind }}">{{ __($label) }}</label>
                            <textarea class="form-control" rows="3" id="maint-{{ $kind }}" name="message" maxlength="4000" required>{{ old('kind') === $kind ? old('message') : '' }}</textarea>
                            <button type="submit" class="btn btn-primary btn-sm" style="margin-top:8px">{{ $kind === 'notice' ? __('Post notice') : __('Add to-do') }}</button>
                        </form>
                        @include('maint::items', ['manage' => true])
                    </section>
                </div>
            @endforeach
        </div>
    @endif
</div>
