@extends('layouts.librenmsv1')
@section('title', __($label))
@section('content')
@include('maint::editor-styles')
@php($listing = ! isset($editing) && ! $adding)
<div class="container-fluid">
    <div class="row">
        <div class="col-xs-12 {{ $listing ? '' : 'col-lg-6' }}">
            <section class="panel panel-default @if (!$listing) maint-editor-panel @endif">
                <div class="panel-heading">@include('maint::navigation', ['current' => 'maint.items.' . $kind])</div>
                @if ($databaseStatus !== \DRP\Maint\MaintenanceDatabase::Ready)
                    <div class="panel-body">
                        <div class="alert alert-warning">{{ __($databaseStatus->value) }}
                            <a class="alert-link" href="{{ route('plugin.settings', ['plugin' => \DRP\Maint\PluginProvider::NAME]) }}">{{ __('Open Database Settings') }}</a>
                        </div>
                    </div>
                @elseif ($listing && $kind === 'todo')
                    @include('maint::todo-table')
                @elseif ($listing)
                    @include('maint::notice-table')
                @else
                    <div class="panel-body" style="padding-bottom:0">
                        @if ($kind === 'notice')
                            <a class="pull-right" href="{{ route('maint.public') }}" target="_blank" rel="noopener">{{ __('Public status page') }} ↗</a>
                        @endif
                        <h1 class="h4" style="margin:0">{{ __($label) }}</h1>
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
                            <button class="btn btn-default" title="{{ __('Load') }}"><i class="fa fa-folder-open" aria-hidden="true"></i> {{ __('Load') }}</button>
                        </form>
                    @endif
                    @include('maint::contact-dialog')
                    <form id="maint-editor" class="panel-body" method="post" action="{{ isset($editing) ? route('maint.items.update', $editing->id) : route('maint.items.store') }}">
                        @csrf
                        @isset($editing)
                            @method('PATCH')
                            @if (!empty($move))
                                <p class="alert alert-info">{{ __('Review the proposed window and save to reschedule. Linked LibreNMS schedules and public times must be updated separately.') }}</p>
                            @endif
                            <input type="hidden" name="revision" value="{{ old('revision', $revision) }}">
                        @else
                            <input type="hidden" name="kind" value="{{ $kind }}">
                        @endisset
                        @if ($kind === 'notice' && ! isset($editing))
                            <p><a class="btn btn-default btn-sm" href="{{ route('maint.items.import') }}" title="{{ __('Import LibreNMS schedule') }}"><i class="fa fa-download" aria-hidden="true"></i> {{ __('Import LibreNMS schedule') }}</a></p>
                        @endif
                        @if ($kind === 'notice')
                            @isset($copy)
                                <p class="alert alert-info">{{ __('Copy of notice') }} #{{ $copy->id }} · {{ __('Set a new window and review the targets. Recipients, automation, linked schedules and public updates are excluded.') }}</p>
                            @endisset
                            @include('maint::notice-fields', ['editing' => $editing ?? $copy ?? null])
                        @else
                            <div class="form-group">
                                <label for="todo-title">{{ __('Title') }}</label>
                                <input class="form-control" id="todo-title" name="title" maxlength="160"
                                       @required(!isset($editing) || filled($editing->title))
                                       placeholder="{{ __('What needs doing?') }}" value="{{ old('title', $editing->title ?? '') }}">
                            </div>
                        @endif
                        @include('maint::assign', ['editing' => $editing ?? $copy ?? null])
                        <div class="form-group">
                            <label for="maint-{{ $kind }}-device">{{ __('Device (optional)') }}</label>
                            <select id="maint-{{ $kind }}-device" name="device_id" class="form-control">
                                <option></option>
                                @php($choice = old('device_id', isset($editing->device_label) ? 'manual:'.$editing->device_label : (isset($copy->device_label) ? 'manual:'.$copy->device_label : null)))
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
                                        <label id="{{ $key }}-label" for="{{ $key }}">{{ __($caption) }} ({{ config('app.timezone') }})</label>
                                        <input type="datetime-local" class="form-control" id="{{ $key }}" name="{{ $key }}" required
                                            value="{{ old('notice_id') ? '' : old($key, str_replace(' ', 'T', substr($move[$key] ?? $editing->$key ?? '', 0, 16))) }}">
                                    </div>
                                @endforeach
                            </div>
                            @if (isset($editing) && $editing->schedule_id)
                                <p class="alert alert-warning">{{ __('Editing this notice does not change the linked schedule. Use Schedule to extend both windows together.') }}</p>
                            @endif
                            <p class="help-block">{{ __('Matching LibreNMS schedules appear after saving. Publishing does not change alert schedules.') }}</p>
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
                        <label for="maint-{{ $kind }}">{{ $kind === 'notice' ? __('Internal Maintenance Description (Required)') : __('Note (optional)') }}</label>
                        <textarea class="form-control" rows="3" id="maint-{{ $kind }}" name="message" maxlength="4000" @required($kind === 'notice')
                            placeholder="{{ $kind === 'notice' ? __('Describe the planned work, affected devices or services, and any instructions for technicians.') : __('Add details or instructions for the technician.') }}">{{ old('message', $editing->message ?? $copy->message ?? $template->message ?? '') }}</textarea>
                        @if ($kind === 'notice' && ! isset($editing))
                            <label for="new-tasks">{{ __('Checklist, one task per line (optional)') }}</label>
                            <textarea class="form-control" name="tasks" id="new-tasks" maxlength="16000">{{ old('tasks', $copyTasks ?? $template->tasks ?? '') }}</textarea>
                        @endif
                        @if ($kind === 'notice')
                            <fieldset style="margin-top:20px">
                                <legend class="h4">{{ __('Customer update') }}</legend>
                                <p id="maint-save-help" class="help-block">{{ __('Use Save changes to keep this draft private. Save and Publish opens a preview for your review.') }}</p>
                                <input type="hidden" name="customer_editor" value="1">
                                @php($draft = json_decode($editing->draft ?? $template->draft ?? '{}', true) ?? [])
                                @php($value = fn ($key, $default) => old($key, $default))
                                @include('maint::customer-fields', ['editor' => true, 'fieldId' => 'editor'])
                            </fieldset>
                            @isset($editing)
                                <fieldset id="maint-closing" hidden disabled>
                                    <input type="hidden" name="close_private" value="0">
                                    <p class="help-block">{{ __('Closing moves this notice to History. Review the final impact and replace any previous message before publishing.') }}</p>
                                    @include('maint::close-warning', ['item' => (object) ['remaining' => $remaining, 'schedule_id' => $editing->schedule_id]])
                                </fieldset>
                            @endisset
                        @endif
                        <div class="maint-actions">
                            @if ($kind === 'notice')
                                <button id="maint-save" type="submit" class="btn btn-default btn-sm" style="margin-top:8px" title="{{ __('Save changes') }}"><i class="fa fa-save" aria-hidden="true"></i> {{ __('Save changes') }}</button>
                                <button type="button" id="maint-preview" class="btn btn-primary btn-sm" style="margin-top:8px"
                                        data-url="{{ route('maint.items.preview', $editing->id ?? []) }}" aria-haspopup="dialog">{{ __('Save and Publish') }}</button>
                                @isset($editing)
                                    <button type="button" id="maint-private" class="btn btn-default btn-sm" style="margin-top:8px" aria-haspopup="dialog" hidden>{{ __('Close without publishing') }}</button>
                                @endisset
                                <p id="maint-preview-error" class="text-danger" role="alert" hidden></p>
                            @else
                                <button type="submit" class="btn btn-primary btn-sm" style="margin-top:8px">{{ isset($editing) ? __('Save changes') : __('Add to-do') }}</button>
                            @endif
                            <a class="btn btn-default btn-sm" style="margin-top:8px" href="{{ route('maint.items.' . $kind) }}" title="{{ __('Cancel') }}"><i class="fa fa-times" aria-hidden="true"></i> {{ __('Cancel') }}</a>
                        </div>
                    </form>
                    @if ($kind === 'notice')
                        @include('maint::notice-publish')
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
                                            if (!this.value) return;
                                            const stop = new Date(this.value + 'Z');
                                            stop.setUTCMinutes(stop.getUTCMinutes() + {{ (int) $template->minutes }});
                                            document.getElementById('ends_at').dispatchEvent(new CustomEvent('maint:set-time', {
                                                detail: stop.toISOString().slice(0, 16)
                                            }));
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
