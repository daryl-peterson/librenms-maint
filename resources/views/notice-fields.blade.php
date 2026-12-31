@php($defaults = json_decode($template->draft ?? '{}', true))
<fieldset>
    <legend class="h4">{{ __('Customer-visible details') }}</legend>
    <p class="help-block">{{ __('These details appear in the next customer update you publish. Saving the notice alone does not change the public page.') }}</p>
    <div class="form-group">
        <label for="notice-title">{{ __('Maintenance title (required)') }}</label>
        <input class="form-control" id="notice-title" name="title" required maxlength="160"
               placeholder="{{ __('FTP server upgrade') }}" value="{{ old('title', $editing->title ?? $defaults['title'] ?? '') }}">
    </div>
    <div class="row">
        <div class="form-group col-sm-6">
            <label for="notice-service">{{ __('Affected service (optional)') }}</label>
            <input class="form-control" id="notice-service" name="service" maxlength="160"
                   placeholder="{{ __('File transfers') }}" value="{{ old('service', $editing->service ?? $defaults['service'] ?? '') }}">
        </div>
        <div class="form-group col-sm-6">
            <label for="notice-area">{{ __('Affected area (optional)') }}</label>
            <input class="form-control" id="notice-area" name="area" maxlength="200"
                   placeholder="{{ __('West district') }}" value="{{ old('area', $editing->area ?? $defaults['area'] ?? '') }}">
        </div>
    </div>
</fieldset>
