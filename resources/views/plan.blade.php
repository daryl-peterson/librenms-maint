<details style="margin:12px 0">
    <summary>{{ __('Recurring notices and plan approval') }}</summary>
    <p class="help-block">{{ __('Create independent private notices with the same duration, assignments and checklist. Recipients, alert schedules and publication settings are omitted.') }}</p>
    <form method="post" class="form-inline" action="{{ route('maint.plan', $item->id) }}">
        @csrf
        <input type="hidden" name="revision" value="{{ $item->revision }}">
        <label>{{ __('Repeat') }}
            <select name="frequency" class="form-control">
                @foreach (['daily', 'weekly', 'monthly'] as $frequency)
                    <option value="{{ $frequency }}" @selected($frequency === 'weekly')>{{ __(ucfirst($frequency)) }}</option>
                @endforeach
            </select>
        </label>
        <label>{{ __('Additional notices') }} <input name="copies" class="form-control" type="number" min="1" max="24" required value="1"></label>
        <button name="action" value="repeat" class="btn btn-default"><i class="fa fa-repeat" aria-hidden="true"></i> {{ __('Create series') }}</button>
    </form>
    @unless ($item->published)
        <p class="help-block">{{ __('Request a second administrator’s approval of the maintenance scope and window before first publication. See Audit for review notes.') }}</p>
        <form method="post" class="form-inline" action="{{ route('maint.plan', $item->id) }}">
            @csrf
            <input type="hidden" name="revision" value="{{ $item->revision }}">
            @if ($item->review === 'pending')
                @if ($item->requested_by != request()->user()?->getAuthIdentifier())
                    <button class="btn btn-success" name="action" value="approve">{{ __('Approve') }}</button>
                    <input class="form-control" name="reason" maxlength="250" aria-label="{{ __('Review note') }}" placeholder="{{ __('Reason for rejection') }}">
                    <button class="btn btn-danger" name="action" value="reject">{{ __('Reject') }}</button>
                @else
                    {{ __('Waiting for another administrator.') }}
                @endif
            @elseif ($item->review !== 'approved')
                <button class="btn btn-primary" name="action" value="request">{{ __('Request approval') }}</button>
            @endif
        </form>
    @endunless
</details>
