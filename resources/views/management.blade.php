@extends('layouts.librenmsv1')
@section('title', __($label))
@section('content')
<div class="container-fluid">
    <div class="row">
        <div class="col-xs-12 col-lg-6">
            <section class="panel panel-default">
                <div class="panel-heading">@include('maint::navigation', ['current' => 'maint.items.' . $kind])</div>
                @if ($databaseStatus !== \DRP\Maint\MaintenanceDatabase::Ready)
                    <div class="panel-body">
                        <div class="alert alert-warning">{{ __($databaseStatus->value) }}
                            <a class="alert-link" href="{{ route('plugin.settings', ['plugin' => \DRP\Maint\PluginProvider::NAME]) }}">{{ __('Open Database Settings') }}</a>
                        </div>
                    </div>
                @else
                    <div class="panel-body" style="padding-bottom:0">
                        <h1 class="h4" style="margin:0">{{ __($label) }}
                            <span class="badge">{{ count($items->get($kind, [])) }}</span>
                        </h1>
                        @if (isset($errors) && $errors->any())
                            <div class="alert alert-danger">{{ $errors->first() }}</div>
                        @endif
                    </div>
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
                    @push('scripts')
                        <script>
                            $(function () {
                                init_select2('#maint-{{ $kind }}-device', 'device', {}, null, @js(__('Search devices')), {width: '100%'});
                            });
                        </script>
                    @endpush
                @endif
            </section>
        </div>
    </div>
</div>
@endsection
