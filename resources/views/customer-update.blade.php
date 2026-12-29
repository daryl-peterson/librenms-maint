@php
    $draft = ! $latest && $item->draft ? json_decode($item->draft, true) : [];
    $restore = (string) old('notice_id') === (string) $item->id;
    $value = fn ($key, $default) => $restore ? old($key, $default) : $default;
@endphp
<form method="post" action="{{ route('maint.progress.store', $item->id) }}">
    @csrf
    <input type="hidden" name="notice_id" value="{{ $item->id }}">
    <input type="hidden" name="quick" value="{{ (int) $quick }}">
    <p class="help-block">{{ __('These fields are public. Publishing does not change LibreNMS alert schedules.') }}</p>
    <div class="form-group">
        <label for="service-{{ $item->id }}">{{ __('Affected service or area') }}</label>
        <input id="service-{{ $item->id }}" name="title" class="form-control" required maxlength="160" value="{{ $value('title', $latest->title ?? $draft['title'] ?? '') }}">
    </div>
    <label for="area-{{ $item->id }}">{{ __('Affected area (public, optional)') }}</label>
    <input class="form-control" name="area" id="area-{{ $item->id }}" maxlength="200" value="{{ $value('area', $latest->area ?? '') }}">
    <label for="eta-{{ $item->id }}">{{ __('Estimated restoration (optional)') }} · {{ config('app.timezone') }}</label>
    <input type="datetime-local" class="form-control" name="restoration_at" id="eta-{{ $item->id }}" value="{{ $value('restoration_at', str_replace(' ', 'T', substr($latest->restoration_at ?? '', 0, 16))) }}">
    <div class="row">
        @foreach (['starts_at' => 'Start', 'ends_at' => 'Expected finish'] as $key => $caption)
            <div class="form-group col-sm-6">
                <label for="{{ $key }}-{{ $item->id }}">{{ __($caption) }} ({{ config('app.timezone') }})</label>
                <input type="datetime-local" class="form-control" id="{{ $key }}-{{ $item->id }}" name="{{ $key }}" required
                    value="{{ $value($key, str_replace(' ', 'T', substr($item->$key ?? '', 0, 16))) }}">
            </div>
        @endforeach
        <div class="form-group col-sm-6">
            <label for="status-{{ $item->id }}">{{ __('Status') }}</label>
            <select class="form-control" name="status" id="status-{{ $item->id }}">
                @foreach (\DRP\Maint\ProgressController::STATES as $key => $label)
                    <option value="{{ $key }}" @selected($value('status', $latest->status ?? 'scheduled') === $key)>{{ __($label) }}</option>
                @endforeach
            </select>
        </div>
        <div class="form-group col-sm-6">
            <label for="impact-{{ $item->id }}">{{ __('Service impact') }}</label>
            <select class="form-control" name="impact" id="impact-{{ $item->id }}">
                <option value="">{{ __('Not specified') }}</option>
                @foreach (\DRP\Maint\ProgressController::IMPACTS as $key => $label)
                    <option value="{{ $key }}" @selected($value('impact', $latest->impact ?? $draft['impact'] ?? '') === $key)>{{ __($label) }}</option>
                @endforeach
            </select>
        </div>
    </div>
    <div class="form-group">
        <label for="body-{{ $item->id }}">{{ __('Public update or completion message') }}</label>
        <textarea id="body-{{ $item->id }}" class="form-control" name="body" rows="3" maxlength="2000" required>{{ $value('body', $draft['body'] ?? '') }}</textarea>
    </div>
    <button class="btn btn-default" name="audience" value="preview" formtarget="_blank">{{ __('Preview update') }}</button>
    <button class="btn btn-default" name="audience" value="preview-complete" formtarget="_blank">{{ __('Preview completion') }}</button>
    <button class="btn btn-primary" name="audience" value="public">{{ __('Publish customer update') }}</button>
    @include('maint::close-warning')
    <button class="btn btn-success" name="audience" value="complete">{{ __('Publish and close') }}</button>
    <p class="help-block">{{ __('Publish and close marks the work Completed. Review the final service impact before publishing.') }}</p>
</form>
