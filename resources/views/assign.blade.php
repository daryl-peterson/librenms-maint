<input type="hidden" name="planning" value="1">
<div class="form-group">
    <label for="tech">{{ __('Primary technician') }}</label>
    <div style="display:flex;align-items:center;gap:8px;max-width:420px">
        <select name="technician_id" class="form-control" id="tech" style="min-width:0">
            <option value="">{{ __('Unassigned') }}</option>
            @foreach ($technicians as $uid => $name)
                <option value="{{ $uid }}" @selected(old('technician_id', $editing->technician_id ?? '') == $uid)>{{ $name }}</option>
            @endforeach
        </select>
        <button type="button" class="btn btn-primary" id="maint-add-tech" aria-haspopup="dialog"
                title="{{ __('Add tech - no login') }}" aria-label="{{ __('Add tech - no login') }}">
            <i class="fa fa-plus" aria-hidden="true"></i>
        </button>
    </div>
    @if ($kind === 'notice')
        <label for="team" style="display:block;margin-top:15px">{{ __('Supporting technicians') }}</label>
        <select id="team" name="supporting[]" multiple class="form-control">
            @foreach ($technicians as $uid => $name)
                <option value="{{ $uid }}" @selected(in_array($uid, (array) old('supporting', json_decode($editing->supporting ?? '[]', true))))>{{ $name }}</option>
            @endforeach
        </select>
        <details style="margin:10px 0" @if (!empty($editing->recipients) || !empty($editing->auto_start)) open @endif>
            <summary style="cursor:pointer">{{ __('Customer email and automatic start') }}</summary>
            <label for="recipients">{{ __('Customer recipients (one email per line, private)') }}</label>
            <textarea class="form-control" name="recipients" id="recipients" maxlength="5000">{{ old('recipients', $editing->recipients ?? '') }}</textarea>
            <label><input type="checkbox" name="auto_start" value="1" @checked(old('auto_start', $editing->auto_start ?? false))> {{ __('Publish the configured start message when the published window begins') }}</label>
            <p><a href="{{ route('maint.automation') }}">{{ __('Review email and automation rules') }}</a> · {{ __('Both require enabled rules. Public updates only go to customer recipients.') }}</p>
        </details>
    @endif
</div>
