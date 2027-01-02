@php($count = $item->tasks->count())
@if ($count)
    @php($percent = round(100 * ($count - $item->remaining) / $count))
    <div>{{ __('Checklist') }} · {{ $count - $item->remaining }}/{{ $count }} ({{ $percent }}%)</div>
    <div class="progress" style="height:8px;margin-bottom:8px">
        <div class="progress-bar progress-bar-success" role="progressbar" aria-label="{{ __('Checklist') }}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $percent }}" style="width:{{ $percent }}%"></div>
    </div>
@endif
@if ($manage)
    <details style="margin-bottom:10px">
        <summary class="text-primary" style="cursor:pointer">{{ __('Manage checklist') }}</summary>
        @foreach ($item->tasks as $task)
            <form class="maint-check" method="post" action="{{ route('maint.checklist', $item->id) }}" style="margin:8px 0;overflow-wrap:anywhere">
                @csrf
                <input type="hidden" name="task" value="{{ $task->id }}">
                <input type="hidden" name="revision" value="{{ \DRP\Maint\Workflow::revision($task) }}">
                <button class="btn btn-xs btn-default" name="operation" value="{{ $task->completed_at ? 'reopen' : 'finish' }}">{{ $task->completed_at ? __('Reopen') : __('Done') }}</button>
                <select name="technician_id" aria-label="{{ __('Assigned technician') }}">
                    <option value="">{{ __('Unassigned') }}</option>
                    @foreach ($technicians as $uid => $name)
                        <option value="{{ $uid }}" @selected($uid == $task->technician_id)>{{ $name }}</option>
                    @endforeach
                </select>
                <button class="btn btn-xs btn-default" name="operation" value="assign" title="{{ __('Assign') }}"><i class="fa fa-user" aria-hidden="true"></i> {{ __('Assign') }}</button>
                <button class="btn btn-xs btn-link" name="operation" value="detach" title="{{ __('Detach') }}"><i class="fa fa-unlink" aria-hidden="true"></i> {{ __('Detach') }}</button>
                <span style="{{ $task->completed_at ? 'text-decoration:line-through' : '' }}">@if (filled($task->title))<strong>{{ $task->title }}</strong> @endif{{ $task->message }}</span>
            </form>
        @endforeach
        <form method="post" action="{{ route('maint.checklist', $item->id) }}" style="margin:10px 0">
            @csrf
            <label for="tasks-{{ $item->id }}">{{ __('New tasks, one per line') }}</label>
            <textarea class="form-control" id="tasks-{{ $item->id }}" name="tasks" maxlength="16000" required></textarea>
            <button class="btn btn-default btn-sm" name="operation" value="add" title="{{ __('Add tasks') }}"><i class="fa fa-plus" aria-hidden="true"></i> {{ __('Add tasks') }}</button>
        </form>
        @if (isset($availableTasks) && $availableTasks->isNotEmpty())
            <form method="post" action="{{ route('maint.checklist', $item->id) }}">
                @csrf
                <label for="attach-{{ $item->id }}">{{ __('Existing open to-do') }}</label>
                <select id="attach-{{ $item->id }}" name="task" class="form-control" required>
                    @foreach ($availableTasks as $candidate)
                        <option value="{{ $candidate->id }}">#{{ $candidate->id }} · {{ \Illuminate\Support\Str::limit(filled($candidate->title) ? $candidate->title : $candidate->message, 90) }}</option>
                    @endforeach
                </select>
                <button class="btn btn-default btn-sm" name="operation" value="attach">{{ __('Attach to-do') }}</button>
            </form>
        @elseif (! isset($availableTasks))
            <a href="{{ route('maint.progress.show', $item->id) }}">{{ __('Attach an existing to-do in Progress') }}</a>
        @endif
    </details>
@endif
