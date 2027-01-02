@php
    $draft = json_decode($item->draft ?? '{}', true) ?? [];
    $restore = (string) old('notice_id') === (string) $item->id;
    $value = fn ($key, $default) => $restore ? old($key, $default) : $default;
@endphp
<form method="post" action="{{ route('maint.progress.store', $item->id) }}">
    @csrf
    <input type="hidden" name="notice_id" value="{{ $item->id }}">
    <input type="hidden" name="revision" value="{{ $restore ? old('revision', $item->revision) : $item->revision }}">
    <input type="hidden" name="quick" value="{{ (int) $quick }}">
    <p class="help-block">{{ __('These fields are public. Publishing does not change LibreNMS alert schedules.') }}</p>
    @if ($quick)
        @include('maint::notice-summary')
    @endif
    @include('maint::customer-fields', ['editor' => false, 'fieldId' => $item->id])
    <button class="btn btn-default" name="audience" value="preview" formtarget="_blank" title="{{ __('Preview update') }}"><i class="fa fa-eye" aria-hidden="true"></i> {{ __('Preview update') }}</button>
    <button class="btn btn-default" name="audience" value="preview-complete" formtarget="_blank" title="{{ __('Preview completion') }}"><i class="fa fa-eye" aria-hidden="true"></i> {{ __('Preview completion') }}</button>
    @include('maint::close-warning')
    <div class="maint-actions">
        <button class="btn btn-primary" name="audience" value="public" title="{{ __('Publish customer update') }}"><i class="fa fa-bullhorn" aria-hidden="true"></i> {{ __('Publish customer update') }}</button>
        <button class="btn btn-success" name="audience" value="complete" title="{{ __('Publish and close') }}"><i class="fa fa-check" aria-hidden="true"></i> {{ __('Publish and close') }}</button>
    </div>
    <p class="help-block">{{ __('Publish and close marks the work Completed. Review the final service impact before publishing.') }}</p>
</form>
