@extends('layouts.librenmsv1')
@section('title', __('Public page branding'))
@section('content')
@include('maint::settings-styles')
<div class="container-fluid">
    <section class="panel panel-default maint-settings" style="max-width:1080px">
        <div class="panel-heading">@include('maint::navigation', ['current' => 'maint.appearance'])</div>
        <div class="panel-body">
            <div class="row">
                <div class="col-md-6">
                    <h2 class="h4">{{ __('Public maintenance page') }}</h2>
                    <p><a href="{{ route('maint.public') }}" target="_blank" rel="noopener">{{ route('maint.public') }} ↗</a></p>
                    <p><a href="{{ route('maint.public.calendar') }}" target="_blank" rel="noopener">{{ __('Public maintenance calendar') }} ↗</a></p>
                    <p>{{ __('JSON feed') }} · <a href="{{ route('maint.feed') }}" target="_blank" rel="noopener">{{ route('maint.feed') }} ↗</a></p>
                    @if (session('branding_saved'))
                        <div class="alert alert-success" role="status">{{ session('branding_saved') }}</div>
                    @endif
                    <form method="post" enctype="multipart/form-data" action="{{ route('maint.branding') }}">
                        @csrf
                        <div class="form-group">
                            <label for="maint-company">{{ __('Company name') }}</label>
                            <input class="form-control" id="maint-company" name="company_name" maxlength="120" value="{{ old('company_name', $companyName) }}">
                            <small class="help-block">{{ __('Leave blank to hide the company name.') }}</small>
                        </div>
                        <div class="form-group">
                            <label for="maint-logo">{{ __('Company logo') }}</label>
                            @if ($companyLogo)
                                <p><img src="{{ $companyLogo }}" alt="{{ __('Current company logo') }}" style="max-width:100%;max-height:80px"></p>
                                <label><input type="checkbox" name="remove_logo" value="1"> {{ __('Remove saved logo') }}</label>
                            @endif
                            <input type="file" name="logo" id="maint-logo" accept="image/png,image/jpeg,image/webp">
                            <small class="help-block">{{ __('PNG, JPEG or WebP up to 2 MB and 3000 × 3000 pixels. Upload a new logo to replace the saved one.') }}</small>
                        </div>
                        @if (isset($errors) && $errors->any())
                            <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
                        @endif
                        <fieldset>
                            <legend>{{ __('Page colors') }}</legend>
                            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(135px,1fr));gap:10px">
                                @foreach (['background'=>'Page background','card'=>'Notice cards','text'=>'Main text','secondary'=>'Dates and times','accent'=>'Header line','company'=>'Company name','border'=>'Borders','link'=>'Links','timeline'=>'Update timeline'] as $key => $label)
                                    <label style="display:flex;align-items:center;gap:8px">
                                        <input type="color" name="colors[{{ $key }}]" data-color="{{ $key }}"
                                               data-default="{{ \DRP\Maint\Branding::COLORS[$key] }}" value="{{ $colors[$key] }}"
                                               style="width:40px;height:34px;cursor:pointer">
                                        {{ __($label) }}
                                    </label>
                                @endforeach
                            </div>
                        </fieldset>
                        <div class="settings-buttons" style="margin-top:18px">
                            <button type="submit" class="btn btn-primary">{{ __('Save branding') }}</button>
                            <button type="button" class="btn btn-default" id="maint-defaults">{{ __('Restore default colors') }}</button>
                        </div>
                    </form>
                </div>
                <div class="col-md-6">
                    <h2 class="h4">{{ __('Live preview') }}</h2>
                    <div id="maint-preview" style="padding:24px;border-radius:10px;background:var(--background);color:var(--text);overflow-wrap:anywhere">
                        <div style="border-top:5px solid var(--accent);padding-top:16px">
                            <img id="preview-logo" alt="" style="max-width:100%;max-height:60px" @if ($companyLogo) src="{{ $companyLogo }}" @else hidden @endif>
                            <strong id="preview-name" style="display:block;color:var(--company);font-size:20px"></strong>
                            <div style="font-size:26px;font-weight:700">{{ __('Service maintenance') }}</div>
                            <small style="color:var(--secondary)">{{ __('All times in') }} {{ config('app.timezone') }}</small>
                        </div>
                        <article style="margin-top:20px;background:var(--card);border:1px solid var(--border);border-radius:12px;padding:18px">
                            <strong>{{ __('Scheduled network maintenance') }}</strong>
                            <div style="margin:12px 0;padding-left:12px;border-left:3px solid var(--timeline)">
                                <small style="color:var(--secondary)">{{ __('Latest update') }} · 10:30</small>
                                <div>{{ __('Our team is verifying service.') }}</div>
                            </div>
                            <strong style="color:var(--link)">{{ __('Earlier updates') }}</strong>
                        </article>
                    </div>
                    <p class="help-block">{{ __('Sample notice. Check that text is readable on both backgrounds before saving.') }}</p>
                </div>
            </div>
        </div>
    </section>
</div>
@endsection
@push('scripts')
<script>
(() => {
    const preview = document.getElementById('maint-preview');
    const name = document.getElementById('maint-company');
    const fields = name.form.querySelectorAll('[data-color]');
    const refresh = () => {
        fields.forEach(field => preview.style.setProperty('--' + field.dataset.color, field.value));
        document.getElementById('preview-name').textContent = name.value;
    };
    name.form.addEventListener('input', refresh);
    document.getElementById('maint-defaults').addEventListener('click', () => {
        fields.forEach(field => field.value = field.dataset.default);
        refresh();
    });
    const logo = document.getElementById('preview-logo');
    const saved = logo.getAttribute('src');
    const file = document.getElementById('maint-logo');
    const remove = name.form.elements.remove_logo;
    let temporary;
    function updateLogo() {
        if (temporary) URL.revokeObjectURL(temporary);
        temporary = file.files.length ? URL.createObjectURL(file.files[0]) : null;
        const src = remove?.checked ? null : temporary || saved;
        logo.hidden = !src;
        if (src) logo.src = src;
    }
    file.addEventListener('change', () => {
        if (remove) remove.checked = false;
        updateLogo();
    });
    remove?.addEventListener('change', () => {
        if (remove.checked) file.value = '';
        updateLogo();
    });
    refresh();
})();
</script>
@endpush
