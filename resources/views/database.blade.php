<section style="margin-bottom:16px;">
    @include('maint::authentication')
    @if (session('maint_success'))
        <div class="alert alert-success" role="status">{{ session('maint_success') }}</div>
    @elseif (session('maint_error'))
        <div class="alert alert-warning" role="alert">{{ session('maint_error') }}</div>
    @else
        <p><strong>{{ __($databaseStatus->value) }}</strong></p>
    @endif
    @if ($databaseStatus === \DRP\Maint\MaintenanceDatabase::Pending)
        <p>{{ __('Back up both databases first. Upgrading applies only Maintenance migrations.') }}</p>
    @endif
    <form method="post" action="{{ route('maint.database.test') }}">
        @csrf
        <button class="btn btn-default" type="submit">{{ __('Test Migrations') }}</button>
        @if ($databaseStatus === \DRP\Maint\MaintenanceDatabase::Pending)
            <button class="btn btn-primary" type="submit" formaction="{{ route('maint.database.upgrade') }}">{{ __('Run Database Upgrade') }}</button>
        @endif
    </form>
    <p class="help-block">{{ __('Test Migrations checks the connection, migration history and maintenance table without changing data.') }}</p>
</section>
