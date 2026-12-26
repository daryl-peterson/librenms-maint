<h2 class="h4">{{ __('Public maintenance page') }}</h2>
<p><a href="{{ route('maint.public') }}" target="_blank" rel="noopener">{{ route('maint.public') }} ↗</a></p>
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
    @foreach (['company_name', 'logo', 'remove_logo'] as $field)
        @if (isset($errors) && $errors->has($field))
            <p class="text-danger" role="alert">{{ $errors->first($field) }}</p>
        @endif
    @endforeach
    <button type="submit" class="btn btn-primary">{{ __('Save branding') }}</button>
</form>
