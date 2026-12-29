@if ($item->remaining ?? 0)
    <div class="checkbox text-warning">
        <label><input name="close_unfinished" value="1" type="checkbox"> {{ __('Allow closing with :count unfinished tasks. They will stay open in To-Dos.', ['count' => $item->remaining]) }}</label>
    </div>
@endif
@if ($item->schedule_id && \DRP\Maint\AutomationController::settings()['end'])
    <div class="checkbox"><label><input type="checkbox" name="end_native" value="1"> {{ __('On completion, also end the linked one-time schedule now and resume alerts.') }}</label></div>
@endif
