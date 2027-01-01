<label for="eta-{{ $fieldId }}">{{ __('Estimated restoration (optional)') }} · {{ config('app.timezone') }}</label>
<input type="datetime-local" class="form-control" name="restoration_at" id="eta-{{ $fieldId }}" value="{{ $value('restoration_at', array_key_exists('restoration_at', $draft) ? $draft['restoration_at'] : str_replace(' ', 'T', substr($latest->restoration_at ?? '', 0, 16))) }}">
<div class="row">
    @unless ($editor)
        @foreach (['starts_at' => 'Start', 'ends_at' => 'Expected finish'] as $key => $caption)
            <div class="form-group col-sm-6">
                <label for="{{ $key }}-{{ $fieldId }}">{{ __($caption) }} ({{ config('app.timezone') }})</label>
                <input type="datetime-local" class="form-control" id="{{ $key }}-{{ $fieldId }}" name="{{ $key }}" required
                    @readonly($key === 'starts_at' && $item->starts_at)
                    value="{{ $value($key, str_replace(' ', 'T', substr($item->$key ?? '', 0, 16))) }}">
            </div>
        @endforeach
    @endunless
    <div class="form-group col-sm-6">
        <label for="status-{{ $fieldId }}">{{ __('Status') }}</label>
        <select class="form-control" name="status" id="status-{{ $fieldId }}">
            @foreach (($editor && isset($editing) ? \DRP\Maint\ProgressController::LABELS : \DRP\Maint\ProgressController::STATES) as $key => $label)
                <option value="{{ $key }}" @selected($value('status', $draft['status'] ?? $latest->status ?? 'scheduled') === $key)>{{ __($label) }}</option>
            @endforeach
        </select>
    </div>
    <div class="form-group col-sm-6">
        <label for="impact-{{ $fieldId }}">{{ __('Service impact') }}</label>
        <select class="form-control" name="impact" id="impact-{{ $fieldId }}">
            <option value="">{{ __('Not specified') }}</option>
            @foreach (\DRP\Maint\ProgressController::IMPACTS as $key => $label)
                <option value="{{ $key }}" @selected($value('impact', array_key_exists('impact', $draft) ? $draft['impact'] : ($latest->impact ?? '')) === $key)>{{ __($label) }}</option>
            @endforeach
        </select>
    </div>
</div>
<div class="form-group">
    <label for="body-{{ $fieldId }}">{{ $editor ? __('Customer message') : __('Public update or completion message') }}</label>
    <textarea id="body-{{ $fieldId }}" class="form-control" name="body" rows="3" maxlength="2000" @required(!$editor)>{{ $value('body', array_key_exists('body', $draft) ? $draft['body'] : ($editor ? ($latest->body ?? '') : '')) }}</textarea>
</div>
