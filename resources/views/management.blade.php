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
                        @if ($kind === 'notice')
                            <a class="pull-right" href="{{ route('maint.public') }}" target="_blank" rel="noopener">{{ __('Public status page') }} ↗</a>
                        @endif
                        <h1 class="h4" style="margin:0">{{ __($label) }}
                            @unless (isset($editing))
                                <span class="badge">{{ count($items->get($kind, [])) }}</span>
                            @endunless
                        </h1>
                        @if (isset($errors) && $errors->any())
                            <div class="alert alert-danger">{{ $errors->first() }}</div>
                        @endif
                    </div>
                    <form class="panel-body" method="post" action="{{ isset($editing) ? route('maint.items.update', $editing->id) : route('maint.items.store') }}">
                        @csrf
                        @isset($editing)
                            @method('PATCH')
                        @else
                            <input type="hidden" name="kind" value="{{ $kind }}">
                        @endisset
                        @if ($kind === 'notice' && ! isset($editing))
                            <p><a class="btn btn-default btn-sm" href="{{ route('maint.items.import') }}">{{ __('Import LibreNMS schedule') }}</a></p>
                        @endif
                        <div class="form-group">
                            <label for="maint-{{ $kind }}-device">{{ __('Device (optional)') }}</label>
                            <select id="maint-{{ $kind }}-device" name="device_id" class="form-control">
                                <option></option>
                                @if ($keepDevice ?? false)
                                    <option value="keep" selected>{{ __('Keep unavailable device') }}</option>
                                @elseif (isset($selectedId))
                                    <option value="{{ $selectedId }}" selected>{{ $selectedName }}</option>
                                @endif
                            </select>
                        </div>
                        @if ($kind === 'notice')
                            <div class="row">
                                @foreach (['starts_at' => 'Start date and time', 'ends_at' => 'Stop date and time'] as $key => $caption)
                                    <div class="form-group col-sm-6">
                                        <label for="{{ $key }}">{{ __($caption) }} ({{ config('app.timezone') }})</label>
                                        <input type="datetime-local" class="form-control" id="{{ $key }}" name="{{ $key }}" required
                                            value="{{ old('notice_id') ? '' : old($key, str_replace(' ', 'T', substr($editing->$key ?? '', 0, 16))) }}">
                                    </div>
                                @endforeach
                            </div>
                            <p class="help-block">{{ __('Matching LibreNMS schedules appear after saving. Publish changes to customer times through Progress.') }}</p>
                        @endif
                        <label class="sr-only" for="maint-{{ $kind }}">{{ __($label) }}</label>
                        <textarea class="form-control" rows="3" id="maint-{{ $kind }}" name="message" maxlength="4000" required>{{ old('message', $editing->message ?? '') }}</textarea>
                        <button type="submit" class="btn btn-primary btn-sm" style="margin-top:8px">{{ isset($editing) ? __('Save changes') : ($kind === 'notice' ? __('Post notice') : __('Add to-do')) }}</button>
                        @isset($editing)
                            <a class="btn btn-default btn-sm" style="margin-top:8px" href="{{ route('maint.items.' . $kind) }}">{{ __('Cancel') }}</a>
                        @endisset
                    </form>
                    @unless (isset($editing))
                        @include('maint::items', ['manage' => true])
                    @endunless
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
