@if ($item->remaining ?? 0)
    <div class="checkbox text-warning">
        <label><input name="close_unfinished" value="1" type="checkbox"> {{ __('Allow closing with :count unfinished tasks. They will stay open in To-Dos.', ['count' => $item->remaining]) }}</label>
    </div>
@endif
