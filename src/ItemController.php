<?php

namespace DRP\Maint;

use Illuminate\Database\Query\Builder;
use Illuminate\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use App\Models\Device;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use \Illuminate\Http\Response;
use LibreNMS\Interfaces\Plugins\PluginManagerInterface;

/**
 * ItemController handles the management of maintenance items within the plugin.
 *
 * @package     librenms-maint
 * @author      Daryl Peterson <daryl.peterson@gmail.com>
 * @copyright   Copyright (c) 2026, Daryl Peterson
 * @license     https://opensource.org MIT License
 * @link        https://github.com/daryl-peterson/
 * @since       0.0.1
 */
final class ItemController {

    /**
     * ItemController constructor.
     *
     * @param PluginManagerInterface $plugins The plugin manager instance.
     *
     * @since 0.0.1
     */
    public function __construct(private PluginManagerInterface $plugins) {
    }

    /**
     * Authorize the current user for plugin administration.
     *
     * @return void
     *
     * @since 0.0.1
     */
    private function authorize(): void {
        Gate::authorize('plugin.admin');
        abort_unless($this->plugins->pluginEnabled(PluginProvider::NAME), 404);
    }

    /**
     * Display the list of maintenance items based on the kind.
     *
     * @param string $kind The kind of maintenance items to display.
     * @return View
     *
     * @since 0.0.1
     */
    public function index(string $kind): View {
        $this->authorize();
        $status = MaintenanceDatabase::status();
        $data = $status === MaintenanceDatabase::Ready ? ActiveItems::load($kind) : [];

        if ($status === MaintenanceDatabase::Ready && request()->boolean('mine')) {
            $uid = (int) request()->user()?->getAuthIdentifier();
            $data['items']->put($kind, $data['items']->get($kind, collect())->filter(fn($item) => in_array($uid, Planning::team($item), true)));
        }
        if ($kind === 'todo' && $status === MaintenanceDatabase::Ready) {
            $data['notices'] = Workflow::noticeChoices($data['items']->get('todo', collect())->pluck('parent_id')->filter()->unique()->all());
            if (request()->has('view')) {
                $id = request()->validate(['view' => 'required|integer|min:1'])['view'];
                $item = $data['items']->get('todo', collect())->firstWhere('id', $id);
                abort_unless($item, 404);

                return view('maint::todo-view', $data + ['item' => $item]);
            }
        }
        $duplicate = $kind === 'notice' && request()->has('duplicate');
        $adding = $duplicate || request()->boolean('add') || ($kind === 'notice' && request()->has('template'));
        if ($adding && !$duplicate && request()->filled('device')) {
            $device = Device::findOrFail(request()->integer('device'));
            Gate::authorize('view', $device);
            $data['selectedId'] = $device->device_id;
            $data['selectedName'] = $device->hostname;
        }
        if (!$adding && $kind === 'notice' && $status === MaintenanceDatabase::Ready) {
            $data += NoticeList::filter($data['items']->get('notice', collect()), $data['devices'], $data['technicians']);
        }
        if ($adding && $kind === 'notice' && $status === MaintenanceDatabase::Ready) {
            $db = DB::connection('maint');
            $data['templates'] = $db->table('maint_templates')->orderBy('name')->get();
            $data['template'] = $data['templates']->firstWhere('id', request()->integer('template'));
            if ($duplicate) {
                $source = $db->table('maint_items')->where('kind', 'notice')->find(
                    request()->integer('duplicate'),
                    ['id', 'title', 'area', 'service', 'message', 'technician_id', 'supporting', 'device_id', 'device_label', 'targets']
                );
                abort_unless($source, 404);
                $data['copy'] = $source;
                $data['template'] = null;
                $data['extras'] = json_decode($source->targets ?? '[]', true);
                $data['copyTasks'] = $db->table('maint_items')->where('parent_id', $source->id)->where('kind', 'todo')
                    ->orderBy('id')->get(['title', 'message'])
                    ->map(fn ($task) => filled($task->title) ? $task->title : $task->message)
                    ->implode("\n");
                $name = ItemDevices::visibleNames(collect([$source]))->get($source->device_id ?? '');
                if ($name) {
                    $data['selectedId'] = $source->device_id;
                    $data['selectedName'] = $name;
                }
            }
        }

        return view('maint::management', $data + [
            'databaseStatus' => $status,
            'kind' => $kind,
            'adding' => $adding,
            'label' => $kind === 'notice'
                ? ($adding ? 'Add maintenance notice' : 'Maintenance notices')
                : ($adding ? 'Add new to-do' : 'To-Do List'),
        ]);
    }

    /**
     * Display the history of completed maintenance items.
     *
     * @param Request $request The HTTP request instance.
     * @return View
     *
     * @since 0.0.1
     */
    public function history(Request $request): View {
        $this->authorize();
        $status = MaintenanceDatabase::status();
        $data = ['databaseStatus' => $status];
        if ($status === MaintenanceDatabase::Ready) {
            $history = DB::connection('maint')->table('maint_items')
                ->whereNotNull('completed_at')
                ->orderByDesc('completed_at')->orderByDesc('id')
                ->simplePaginate(25, ['*'], 'page', max(1, $request->integer('page', 1)));
            $data['history'] = $history;
            $data['devices'] = ItemDevices::visibleNames($history->getCollection());
            NoticeSchedules::attach($history->getCollection()->where('kind', 'notice'), $data['devices']);
        }

        return view('maint::history', $data);
    }

    /**
     * Get the query builder for maintenance items.
     *
     * @return Builder
     *
     * @since 0.0.1
     */
    private function items(): Builder {
        $this->authorize();
        abort_unless(MaintenanceDatabase::status() === MaintenanceDatabase::Ready, 503);

        return DB::connection('maint')->table('maint_items');
    }

    /**
     * Add or update a contact for maintenance items.
     *
     * @param Request $request The HTTP request instance.
     * @return RedirectResponse|JsonResponse
     *
     * @since 0.0.1
     */
    public function contact(Request $request): RedirectResponse|JsonResponse {
        Workflow::authorize($this->plugins);
        $data = $request->validate(['name' => 'required|string|max:150', 'kind' => 'required|in:todo,notice']);
        $name = trim($data['name']);
        $db = DB::connection('maint');
        $db->transaction(function () use ($db, $name) {
            if ($db->table('maint_contacts')->insertOrIgnore(['name' => $name])) {
                Workflow::log(null, 'Added technician', $name);
            }
        });
        $contact = $db->table('maint_contacts')->where('name', $name)->firstOrFail();
        $id = Planning::CONTACT_BASE + $contact->id;
        if ($request->expectsJson()) {
            return response()->json(['id' => $id, 'label' => $contact->name . ' *']);
        }

        return redirect()->route('maint.items.' . $data['kind'], ['add' => 1])->withInput(['technician_id' => $id]);
    }

    /**
     * Preview a maintenance item.
     *
     * @param Request $request The HTTP request instance.
     * @param int|null $id The ID of the maintenance item.
     * @return Response
     *
     * @since 0.0.1
     */
    public function preview(Request $request, ?int $id = null): Response {
        $items = $this->items();
        $item = null;
        if ($id !== null) {
            $item = $items->where('kind', 'notice')->whereNull('completed_at')->find($id);
            abort_unless($item, 404);
            Workflow::checkRevision($request, $item, MaintenanceJobs::latest($id));
        } else {
            $request->validate(['kind' => 'required|in:notice']);
        }
        $fields = $this->validatedFields($request, $item?->kind);
        if (!$item) {
            $this->newNoticeTasks($request, $fields);
        }
        if ($request->input('status') === 'completed') {
            Workflow::checkClose($id, $request);
            if ($request->boolean('close_private')) {
                return new \Illuminate\Http\Response('', 200, [
                    'Cache-Control' => 'private, no-store',
                    'X-Maint-Preview' => NoticePublication::issue($request, $item),
                ]);
            }
        }
        if ($item) {
            PlanController::checkPublication($item, $fields);
        }
        $public = NoticePublication::editorFields($request, $fields);
        $token = NoticePublication::issue($request, $item);
        $response = NoticePublication::preview($this->plugins, $id, $public);
        $response->headers->set('X-Maint-Preview', $token);

        return $response;
    }

    /**
     * Create new notice tasks based on the request and fields.
     *
     * @param Request $request The HTTP request instance.
     * @param array $fields The validated fields.
     * @return array The list of tasks.
     *
     * @since 0.0.1
     */
    private function newNoticeTasks(Request $request, array &$fields): array {
        $data = $request->validate(['template_id' => 'nullable|integer|min:1', 'tasks' => 'nullable|string|max:16000']);
        if (! empty($data['template_id'])) {
            $template = DB::connection('maint')->table('maint_templates')->find($data['template_id']);
            abort_unless($template, 404);
            $fields['draft'] ??= $template->draft;
            if (! $request->has('tasks')) {
                $data['tasks'] = $template->tasks;
            }
        }

        return Workflow::tasks($data['tasks'] ?? null);
    }

    /**
     * Store a new maintenance item.
     *
     * @param Request $request The HTTP request instance.
     * @return RedirectResponse
     *
     * @since 0.0.1
     */
    public function store(Request $request): RedirectResponse {
        $items = $this->items();
        $fields = $this->validatedFields($request);
        $items->getConnection()->transaction(function () use ($items, $fields, $request) {
            $tasks = [];
            $publication = null;
            if ($fields['kind'] === 'notice') {
                $tasks = $this->newNoticeTasks($request, $fields);
                $publication = NoticePublication::confirm($request, null, $fields);
            }
            Workflow::changeParent($fields);
            $id = $items->insertGetId($fields + ['created_at' => now(), 'updated_at' => now()]);
            Workflow::log($id, 'Created ' . $fields['kind'], $fields['starts_at'] ?? '');
            Workflow::logParentChange($id, null, $fields['parent_id'] ?? null);
            Workflow::addTasks($id, $tasks);
            MaintenanceJobs::queue((clone $items)->find($id), 'assigned', null, (string) $id, 'team');
            if ($publication) {
                NoticePublication::publish($id, $publication);
            }
        });

        return $this->afterSave($request, $fields['kind']);
    }

    /**
     * Show the form for editing a maintenance item.
     *
     * @param Request $request The HTTP request instance.
     * @param int $id The ID of the maintenance item.
     * @return View
     *
     * @since 0.0.1
     */
    public function edit(Request $request, int $id): View {
        $item = $this->items()->where('id', $id)->whereNull('completed_at')->first();
        abort_unless($item, 404);

        $latest = $item->kind === 'notice' ? MaintenanceJobs::latest($id) : null;
        $move = [];
        if ($item->kind === 'notice' && $request->has('move')) {
            $request->validate(['move' => 'required|date_format:Y-m-d']);
            Workflow::checkRevision($request, $item, $latest);
            $zone = config('app.timezone');
            $start = \Carbon\CarbonImmutable::parse($item->starts_at, $zone);
            $duration = \Carbon\CarbonImmutable::parse($item->ends_at, $zone)->timestamp - $start->timestamp;
            $next = $start->setDateFrom($request->input('move'));
            if ($duration <= 0 || $next->format('H:i') !== $start->format('H:i')) {
                throw \Illuminate\Validation\ValidationException::withMessages(['move' => __('Choose a valid local time in the editor.')]);
            }
            $move = ['starts_at' => $next->toDateTimeString(), 'ends_at' => $next->addRealSeconds($duration)->toDateTimeString()];
        }
        $selected = $request->old('device_id', $item->device_id);
        $deviceId = filter_var($selected, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $device = $deviceId ? Device::find($deviceId) : null;
        $hostname = $device && Gate::allows('view', $device) ? $device->hostname : null;

        return view('maint::management', [
            'databaseStatus' => MaintenanceDatabase::Ready,
            'move' => $move,
            'editing' => $item,
            'remaining' => $item->kind === 'notice'
                ? $this->items()->where('parent_id', $id)->whereNull('completed_at')->count() : 0,
            'latest' => $latest,
            'revision' => Workflow::revision($item, $latest),
            'notices' => $item->kind === 'todo' ? Workflow::noticeChoices(array_filter([$item->parent_id])) : collect(),
            'technicians' => Planning::users(),
            'extras' => json_decode($item->targets ?? '[]', true),
            'kind' => $item->kind,
            'label' => $item->kind === 'notice' ? 'Edit maintenance notice' : 'Edit to-do',
            'selectedId' => $hostname ? $deviceId : null,
            'selectedName' => $hostname,
            'keepDevice' => $selected === 'keep' || ($deviceId && ! $hostname && $deviceId === (int) $item->device_id),
        ]);
    }

    /**
     * Update a maintenance item.
     *
     * @param Request $request The HTTP request instance.
     * @param int $id The ID of the maintenance item.
     * @return RedirectResponse
     *
     * @since 0.0.1
     */
    public function update(Request $request, int $id): RedirectResponse {
        $items = $this->items();
        $kind = $items->getConnection()->transaction(function () use ($items, $request, $id) {
            $query = $items->where('id', $id)->whereNull('completed_at');
            $item = (clone $query)->lockForUpdate()->first();
            abort_unless($item, 404);
            Workflow::checkRevision($request, $item, $item->kind === 'notice' ? MaintenanceJobs::latest($id) : null);
            $fields = $this->validatedFields($request, $item->kind);
            $closing = $item->kind === 'notice' && $request->input('status') === 'completed';
            if ($closing) {
                $request->validate(['publish_token' => 'required|string']);
                Workflow::checkClose($id, $request);
            }
            $publication = $item->kind === 'notice' ? NoticePublication::confirm($request, $item, $fields) : null;
            if ($publication) {
                PlanController::checkPublication($item, $fields);
            } elseif ($item->review && PlanController::changed($item, $fields) && !MaintenanceJobs::latest($id)) {
                $fields['review'] = 'pending';
                $fields['requested_by'] = $request->user()->getAuthIdentifier();
            }
            Workflow::changeParent($fields, $item->parent_id);
            $query->update($fields + ['updated_at' => now()]);
            $changes = [];
            foreach ($fields as $key => $value) {
                if ($key === 'draft') {
                    continue;
                }
                if ($key === 'recipients') {
                    if ((string) $item->recipients !== (string) $value) {
                        $changes[] = 'customer recipients changed';
                    }
                    continue;
                }
                if ((string) $item->$key !== (string) $value) {
                    $changes[] = $key === 'message' ? 'message' : "$key: {$item->$key} → $value";
                }
            }
            $after = (clone $query)->first();
            Workflow::logParentChange($id, $item->parent_id, $after->parent_id);
            if (!$closing && Planning::team($item) !== Planning::team($after)) {
                MaintenanceJobs::queue($after, 'assigned', null, (string) now()->getTimestampMs(), 'team');
            }
            Workflow::log($id, 'Edited ' . $item->kind, implode(', ', $changes));

            if ($closing) {
                $query->update(['completed_at' => now()]);
                if (!$publication) {
                    Planning::removePending($id);
                    Workflow::log($id, 'Closed without publishing');
                    MaintenanceJobs::queue($after, 'completed', null, (string) now()->getTimestampMs(), 'team');
                }
            }
            if ($publication) {
                NoticePublication::publish($id, $publication);
            }
            if ($closing) {
                NativeController::endOnClose($id, $request, $this->plugins);

                return $item->schedule_id ? 'native' : 'history';
            }

            return $item->kind;
        });

        if ($kind === 'native') {
            return redirect()->route('maint.native', $id);
        }

        return $this->afterSave($request, $kind);
    }

    /**
     * Handle the response after saving a maintenance item.
     *
     * @param Request $request The HTTP request instance.
     * @param string $kind The kind of maintenance item.
     * @return RedirectResponse
     *
     * @since 0.0.1
     */
    private function afterSave(Request $request, string $kind): RedirectResponse {
        $response = redirect()->route('maint.items.' . $kind);
        if ($kind === 'notice' && $request->boolean('customer_editor')) {
            $response->with('maint_notice_saved', $request->has('publish_token')
                ? __('Notice saved and customer update published.')
                : __('Notice saved. No customer update was published.'));
        }

        return $response;
    }

    /**
     * Validate and return the fields from the request.
     *
     * @param Request $request The HTTP request instance.
     * @param string|null $kind The kind of maintenance item.
     * @return array The validated fields.
     *
     * @since 0.0.1
     */
    private function validatedFields(Request $request, ?string $kind = null): array {
        $selection = $request->input('device_id');
        $manual = is_string($selection) && str_starts_with($selection, 'manual:');
        $rules = [
            'device_id' => 'nullable|integer|min:1|max:4294967295',
            'message' => 'required|string|max:4000',
        ];
        if ($manual) {
            $request->merge(['manual_label' => trim(substr($selection, 7))]);
            unset($rules['device_id']);
            $rules['manual_label'] = ['required', 'string', 'max:255', 'regex:/^[^\p{Cc}]+$/u'];
        }
        if ($kind === null) {
            $rules['kind'] = 'required|string|in:notice,todo';
        } elseif ($request->input('device_id') === 'keep') {
            unset($rules['device_id']);
        }
        $notice = ($kind ?? $request->input('kind')) === 'notice';
        if (! $notice) {
            $rules['title'] = ['nullable', 'string', 'max:160', 'regex:/^[^\p{Cc}]+$/u'];
            $rules['message'] = 'required_without:title|nullable|string|max:4000';
            $rules['parent_id'] = 'sometimes|nullable|integer|min:1';
            $rules['priority'] = 'sometimes|required|integer|between:1,4';
        }
        if ($notice && $kind === null && $request->filled('template_id') && ! $request->filled('ends_at')) {
            $request->validate(['template_id' => 'integer|min:1', 'starts_at' => ProgressController::WINDOW_RULES['starts_at']]);
            $minutes = DB::connection('maint')->table('maint_templates')->where('id', $request->integer('template_id'))->value('minutes');
            if ($minutes) {
                $request->merge(['ends_at' => \Carbon\CarbonImmutable::parse($request->input('starts_at'), 'UTC')
                    ->addMinutes((int) $minutes)->format('Y-m-d\TH:i')]);
            }
        }
        if ($notice) {
            $rules += ProgressController::WINDOW_RULES + [
                'title' => ['required', 'string', 'max:160', 'regex:/^[^\p{Cc}]+$/u'],
                'service' => 'nullable|string|max:160',
                'area' => 'nullable|string|max:200',
                'targets' => 'array|max:100',
                'targets.*' => ['string', 'distinct', 'regex:/^[gl]?[1-9][0-9]{0,9}$/'],
            ];
        }
        $fields = $request->validate($rules);
        if (!$notice) {
            $fields['message'] ??= '';
        }
        if ($manual) {
            $fields['device_label'] = $fields['manual_label'];
            $fields['device_id'] = null;
            unset($fields['manual_label']);
        } elseif ($request->has('device_id') && $selection !== 'keep') {
            $fields['device_label'] = null;
        }
        if ($notice) {
            $keys = array_values(array_diff($fields['targets'] ?? [], [(string) ($fields['device_id'] ?? '')]));
            Targets::resolve($keys);
            $fields['targets'] = $keys ? json_encode($keys, JSON_THROW_ON_ERROR) : null;
            foreach (array_keys(ProgressController::WINDOW_RULES) as $key) {
                $fields[$key] = str_replace('T', ' ', $fields[$key]) . ':00';
            }
        }
        if (isset($fields['device_id'])) {
            $device = Device::find($fields['device_id']);
            if (! $device || Gate::denies('view', $device)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'device_id' => __('Choose an available device or leave the field blank.'),
                ]);
            }
        }

        if ($kind === null || $request->hasAny(['planning', 'technician_id', 'supporting', 'recipients', 'auto_start'])) {
            $fields += Planning::fields($request, $notice);
        }

        if ($request->boolean('close_private') && $request->input('status') !== 'completed') {
            throw \Illuminate\Validation\ValidationException::withMessages(['status' => __('Select Completed to close a notice.')]);
        }
        if ($request->input('status') === 'completed') {
            if ($kind !== 'notice' || !$request->boolean('customer_editor')) {
                throw \Illuminate\Validation\ValidationException::withMessages(['status' => __('Only existing notices can be closed.')]);
            }
        } elseif ($notice && $request->boolean('customer_editor') && !$request->has('publish_token')) {
            $fields['draft'] = json_encode(NoticePublication::customerFields($request, true), JSON_THROW_ON_ERROR);
        }

        return $fields;
    }
    /**
     * Show the confirmation page for deleting a maintenance item.
     *
     * @param int $id The ID of the maintenance item.
     * @return View
     *
     * @since 0.0.1
     */
    public function confirmDelete(int $id): View {
        $item = $this->items()->find($id);
        abort_unless($item, 404);

        return view('maint::confirm-delete', [
            'item' => $item,
            'devices' => ItemDevices::visibleNames(collect([$item])),
            'current' => $this->listRoute($item),
            'revision' => $this->revision($item),
        ]);
    }

    /**
     * Delete a maintenance item.
     *
     * @param Request $request The HTTP request instance.
     * @param int $id The ID of the maintenance item.
     * @return RedirectResponse
     *
     * @since 0.0.1
     */
    public function destroy(Request $request, int $id): RedirectResponse {
        $items = $this->items();
        $fields = $request->validate(['confirm' => 'required|accepted', 'revision' => 'required|string|size:64']);

        return $items->getConnection()->transaction(function () use ($items, $id, $fields) {
            $item = (clone $items)->lockForUpdate()->find($id);
            abort_unless($item, 404);
            if ($fields['revision'] !== $this->revision($item)) {
                return redirect()->route('maint.items.confirm-delete', $id)
                    ->with('maint_changed', __('This item changed. Review it again before deleting.'));
            }

            if ($item->parent_id) {
                Workflow::log($item->parent_id, 'Deleted checklist task', '#' . $id);
            }
            $items->getConnection()->table('maint_items')->where('parent_id', $id)->update(['parent_id' => null]);
            Workflow::log($id, 'Deleted ' . $item->kind, $item->schedule_id ? 'Native schedule retained #' . $item->schedule_id : '');
            $items->getConnection()->table('maint_deliveries')->where('item_id', $id)->delete();
            $items->where('id', $id)->delete();

            return redirect()->route($this->listRoute($item));
        });
    }
    /**
     * Get the route name for listing maintenance items.
     *
     * @param object $item The maintenance item.
     * @return string The route name.
     *
     * @since 0.0.1
     */
    private function listRoute(object $item): string {
        return 'maint.items.' . ($item->completed_at === null ? $item->kind : 'history');
    }

    /**
     * Get the revision hash for a maintenance item.
     *
     * @param object $item The maintenance item.
     * @return string The revision hash.
     *
     * @since 0.0.1
     */
    private function revision(object $item): string {
        $lastUpdate = DB::connection('maint')->table('maint_updates')
            ->where('item_id', $item->id)->max('id');

        return hash('sha256', serialize([$item, $lastUpdate]));
    }

    /**
     * Mark a maintenance item as completed.
     *
     * @param int $id The ID of the maintenance item.
     * @return RedirectResponse
     *
     * @since 0.0.1
     */
    public function complete(int $id): RedirectResponse {
        return $this->setCompleted($id, true);
    }

    /**
     * Reopen a maintenance item.
     *
     * @param int $id The ID of the maintenance item.
     * @return RedirectResponse
     *
     * @since 0.0.1
     */
    public function reopen(int $id): RedirectResponse {
        return $this->setCompleted($id, false);
    }

    /**
     * Set the completion status of a maintenance item.
     *
     * @param int $id The ID of the maintenance item.
     * @param bool $completed The completion status.
     * @return RedirectResponse
     *
     * @since 0.0.1
     */
    private function setCompleted(int $id, bool $completed): RedirectResponse {
        $query = $this->items()->where('id', $id);
        $db = $query->getConnection();

        return $db->transaction(function () use ($query, $db, $id, $completed) {
            $item = (clone $query)->lockForUpdate()->first();
            abort_unless($item, 404);
            if (($item->completed_at !== null) !== $completed) {
                if ($completed && $item->kind === 'notice') {
                    Workflow::checkClose($id, request());
                }
                Workflow::log($id, ($completed ? 'Completed ' : 'Reopened ') . $item->kind, $item->parent_id ? 'Checklist #' . $item->parent_id : '');
                if ($item->parent_id) {
                    Workflow::log($item->parent_id, $completed ? 'Completed task' : 'Reopened task', '#' . $id);
                }
                $query->update(['completed_at' => $completed ? now() : null, 'updated_at' => now()]);
                if ($completed && $item->kind === 'notice') {
                    MaintenanceJobs::published($id, true);
                } elseif (! $completed) {
                    Planning::removePending($id);
                }
                if ($completed && $item->schedule_id) {
                    NativeController::endOnClose($id, request(), $this->plugins);
                    return redirect()->route('maint.native', $id);
                }
                if (! $completed && $item->kind === 'notice') {
                    // Reopening internal work must not republish an old customer window.
                    $db->table('maint_updates')->where('item_id', $id)->update(['published' => false]);
                }
            }

            return redirect()->route('maint.items.' . $item->kind);
        });
    }
}
