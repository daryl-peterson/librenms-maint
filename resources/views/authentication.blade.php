@if (isset($errors) && $errors->any())
    <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
@endif
<p>{{ $hasDatabaseAuth ? __('Maintenance uses its own saved login.') : __('Using the shared PLUGIN_DB defaults.') }}
    {{ __('Use the same database as Device Backups. Saving here changes only Maintenance.') }}</p>
<form method="post" action="{{ route('maint.database.credentials') }}" style="margin-bottom:16px">
    @csrf
    @foreach (['database' => 'Database', 'host' => 'Database Host', 'port' => 'Database Port', 'username' => 'Database Username'] as $key => $label)
        <div class="form-group">
            <label for="maint-db-{{ $key }}">{{ __($label) }}</label>
            <input id="maint-db-{{ $key }}" class="form-control" name="{{ $key }}" required
                value="{{ old($key, $databaseFields[$key] ?? '') }}" type="{{ $key === 'port' ? 'number' : 'text' }}">
        </div>
    @endforeach
    <div class="form-group">
        <label for="maint-db-password">{{ __('Database Password') }}</label>
        <input id="maint-db-password" class="form-control" type="password" name="password" required
            autocomplete="new-password" aria-describedby="maint-password-help">
        <span class="help-block" id="maint-password-help">{{ __('Enter the password each time you save. Stored passwords are never displayed.') }}</span>
    </div>
    <button class="btn btn-primary" type="submit">{{ __('Test and Save Settings') }}</button>
</form>
