@extends('layouts.librenmsv1')
@section('title', __($label))
@section('content')
@php($todoList = $kind === 'todo' && ! isset($editing))
@if ($todoList)
    <style>
        .maint-add { display:grid; gap:12px; align-items:end; grid-template-columns:minmax(0,1fr) minmax(0,1.25fr) minmax(0,1.3fr) minmax(105px,.55fr) minmax(0,2fr) auto }
        .maint-add .form-group { min-width:0; margin:0 }
        .maint-add textarea { min-height:34px; resize:vertical }
        .maint-add .select2-container { max-width:100% }
        @media (max-width:1199px) { .maint-add { grid-template-columns:repeat(2,minmax(0,1fr)) } }
        @media (max-width:600px) { .maint-add { grid-template-columns:minmax(0,1fr) } }
    </style>
@endif
<div class="container-fluid">
    <div class="row">
        <div class="col-xs-12 {{ $todoList ? '' : 'col-lg-6' }}">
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
                        @unless (isset($editing))
                            <a class="{{ $todoList ? 'pull-right' : '' }}" href="{{ route('maint.items.'.$kind, request()->boolean('mine') ? [] : ['mine' => 1]) }}">{{ request()->boolean('mine') ? __('Show all') : ($kind === 'notice' ? __('My Maintenance') : __('My To-Dos')) }}</a>
                        @endunless
                        <h1 class="h4" style="margin:0">{{ __($label) }}
                            @unless (isset($editing))
                                <span class="badge">{{ count($items->get($kind, [])) }}</span>
                            @endunless
                        </h1>
                        @if (isset($errors) && $errors->any())
                            <div class="alert alert-danger">{{ $errors->first() }}</div>
                        @endif
                    </div>
                    @if ($kind === 'notice' && ! isset($editing) && $templates->isNotEmpty())
                        <form method="get" class="panel-body form-inline" action="{{ route('maint.items.notice') }}">
                            <label for="template">{{ __('Start from a template') }}</label>
                            <select name="template" id="template" class="form-control">
                                <option value="">{{ __('Blank notice') }}</option>
                                @foreach ($templates as $choice)
                                    <option value="{{ $choice->id }}" @selected($choice->id === ($template->id ?? null))>{{ $choice->name }}</option>
                                @endforeach
                            </select>
                            <button class="btn btn-default">{{ __('Load') }}</button>
                        </form>
                    @endif
                    @unless (isset($editing))
                        <details style="margin:12px 15px 0" @if (isset($errors) && $errors->has('name')) open @endif>
                            <summary style="cursor:pointer">{{ __('Add technician without a login') }}</summary>
                            <form class="form-inline" method="post" action="{{ route('maint.items.contact') }}">
                                @csrf
                                <input type="hidden" name="kind" value="{{ $kind }}">
                                <label for="contact-name">{{ __('Full name') }}</label>
                                <input class="form-control" name="name" id="contact-name" required maxlength="150" value="{{ old('name') }}">
                                <button class="btn btn-default">{{ __('Add technician') }}</button>
                                <p class="help-block">{{ __('Saves a reusable name in Maintenance only. No account or email reminders. Add the name before filling out the form below.') }}</p>
                            </form>
                        </details>
                    @endunless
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
                        @if ($todoList)
                            <div class="maint-add">
                        @endif
                        @include('maint::assign')
                        <div class="form-group">
                            <label for="maint-{{ $kind }}-device">{{ __('Device (optional)') }}</label>
                            <select id="maint-{{ $kind }}-device" name="device_id" class="form-control">
                                <option></option>
                                @php($choice = old('device_id', isset($editing->device_label) ? 'manual:'.$editing->device_label : null))
                                @if (is_string($choice) && str_starts_with($choice, 'manual:'))
                                    <option value="{{ $choice }}" selected>{{ substr($choice, 7) }} ({{ __('Unmonitored') }})</option>
                                @elseif ($keepDevice ?? false)
                                    <option value="keep" selected>{{ __('Keep unavailable device') }}</option>
                                @elseif (isset($selectedId))
                                    <option value="{{ $selectedId }}" selected>{{ $selectedName }}</option>
                                @endif
                            </select>
                        </div>
                        @if ($kind === 'notice')
                            <div class="form-group">
                                <label for="maint-targets">{{ __('Additional devices, groups and locations') }}</label>
                                <select id="maint-targets" multiple name="targets[]" class="form-control">
                                    @php($savedTargets = \DRP\Maint\Targets::resolve(array_filter((array) old('targets', $extras ?? []), fn ($key) => is_string($key) && preg_match('/^[gl]?[1-9][0-9]{0,9}$/', $key)), false))
                                    @foreach ($savedTargets['names'] as $key => $name)
                                        <option value="{{ $key }}" selected>{{ $name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            @isset($template)
                                <input type="hidden" name="template_id" value="{{ $template->id }}">
                                <p>{{ __('Default duration') }} · {{ $template->minutes }} {{ __('minutes') }}</p>
                            @endisset
                            <div class="row">
                                @foreach (['starts_at' => 'Start date and time', 'ends_at' => 'Stop date and time'] as $key => $caption)
                                    <div class="form-group col-sm-6">
                                        <label for="{{ $key }}">{{ __($caption) }} ({{ config('app.timezone') }})</label>
                                        <input type="datetime-local" class="form-control" id="{{ $key }}" name="{{ $key }}" required
                                            value="{{ old('notice_id') ? '' : old($key, str_replace(' ', 'T', substr($editing->$key ?? '', 0, 16))) }}">
                                    </div>
                                @endforeach
                            </div>
                            @if (isset($editing) && $editing->schedule_id)
                                <p class="alert alert-warning">{{ __('Editing this notice does not change the linked schedule. Use Schedule to extend both windows together.') }}</p>
                            @endif
                            <p class="help-block">{{ __('Matching LibreNMS schedules appear after saving. Publish changes to customer times through Progress.') }}</p>
                        @endif
                        @if ($kind === 'todo')
                            <div class="form-group">
                                <label for="todo-parent">{{ __('Maintenance (optional)') }}</label>
                                <select class="form-control" id="todo-parent" name="parent_id">
                                    <option value="">{{ __('Standalone') }}</option>
                                    @foreach ($notices as $notice)
                                        @if (! $notice->completed_at || ($editing->parent_id ?? null) == $notice->id)
                                            <option value="{{ $notice->id }}" @selected(old('parent_id', $editing->parent_id ?? '') == $notice->id)>{{ $notice->label }}</option>
                                        @endif
                                    @endforeach
                                </select>
                            </div>
                            <div class="form-group">
                                <label for="todo-priority">{{ __('Priority') }}</label>
                                <select class="form-control" id="todo-priority" name="priority" required>
                                    @foreach (\DRP\Maint\Planning::PRIORITIES as $rank => $priority)
                                        <option value="{{ $rank }}" @selected(old('priority', $editing->priority ?? 2) == $rank)>{{ __($priority) }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endif
                        @if ($todoList)
                            <div class="form-group">
                                <label for="maint-todo">{{ __('To-do') }}</label>
                                <textarea class="form-control" rows="1" id="maint-todo" name="message" maxlength="4000" required placeholder="{{ __('What needs doing?') }}">{{ old('message') }}</textarea>
                            </div>
                            <button type="submit" class="btn btn-primary">{{ __('Add to-do') }}</button>
                            </div>
                        @else
                            <label class="sr-only" for="maint-{{ $kind }}">{{ __($label) }}</label>
                            <textarea class="form-control" rows="3" id="maint-{{ $kind }}" name="message" maxlength="4000" required>{{ old('message', $editing->message ?? $template->message ?? '') }}</textarea>
                            @if ($kind === 'notice' && ! isset($editing))
                                <label for="new-tasks">{{ __('Checklist, one task per line (optional)') }}</label>
                                <textarea class="form-control" name="tasks" id="new-tasks" maxlength="16000">{{ old('tasks', $template->tasks ?? '') }}</textarea>
                            @endif
                            <button type="submit" class="btn btn-primary btn-sm" style="margin-top:8px">{{ isset($editing) ? __('Save changes') : ($kind === 'notice' ? __('Post notice') : __('Add to-do')) }}</button>
                            @isset($editing)
                                <a class="btn btn-default btn-sm" style="margin-top:8px" href="{{ route('maint.items.' . $kind) }}">{{ __('Cancel') }}</a>
                            @endisset
                        @endif
                    </form>
                    @if ($todoList)
                        @include('maint::todo-table')
                    @elseif (! isset($editing))
                        @include('maint::items', ['manage' => true])
                    @endif
                    @push('scripts')
                        <script>
                            $(function () {
                                @if ($kind === 'notice')
                                    $('#maint-targets').select2({
                                        width: '100%', ajax: {url: @js(route('ajax.select.devices-groups-locations')), delay: 150}
                                    });
                                    @isset($template)
                                        $('#starts_at').on('change', function () {
                                            if (this.value) {
                                                const stop = new Date(this.value + 'Z');
                                                stop.setUTCMinutes(stop.getUTCMinutes() + {{ (int) $template->minutes }});
                                                $('#ends_at').val(stop.toISOString().slice(0, 16));
                                            }
                                        });
                                    @endisset
                                @endif
                                init_select2('#maint-{{ $kind }}-device', 'device', {}, null, @js(__('Search devices or type a name')), {
                                    width: '100%',
                                    tags: true,
                                    createTag: function (params) {
                                        const name = (params.term || '').trim();
                                        if (!name || name.length > 255) return null;
                                        return {id: 'manual:' + name, text: name + ' (' + @js(__('Unmonitored')) + ')'};
                                    },
                                    insertTag: function (results, tag) { results.push(tag); }
                                });
                            });
                        </script>
                    @endpush
                @endif
            </section>
        </div>
    </div>
</div>
@endsection
