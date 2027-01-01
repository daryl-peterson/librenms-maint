<?php

namespace DRP\Maint;

use Illuminate\Http\{Request, RedirectResponse};
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use LibreNMS\Interfaces\Plugins\PluginManagerInterface;

/**
 * Controller for handling workflow operations in LibreNMS maintenance.
 *
 * @package     librenms-maint
 * @author      Daryl Peterson <daryl.peterson@gmail.com>
 * @copyright   Copyright (c) 2026, Daryl Peterson
 * @license     https://opensource.org MIT License
 * @link        https://github.com/daryl-peterson/
 * @since       0.0.1
 */
final class WorkflowController {
    /**
     * WorkflowController constructor.
     *
     * @param PluginManagerInterface $plugins
     *
     * @since 0.0.1
     */
    public function __construct(private PluginManagerInterface $plugins) {
    }

    /**
     * Handle checklist operations for a maintenance notice.
     *
     * @param Request $request
     * @param int $id
     * @return RedirectResponse
     *
     * @since 0.0.1
     */
    public function checklist(Request $request, int $id): RedirectResponse {
        Workflow::authorize($this->plugins);
        $data = $request->validate([
            'operation' => 'required|in:add,attach,detach,finish,reopen,assign',
            'technician_id' => 'nullable|integer|min:1',
            'tasks' => 'required_if:operation,add|string|max:16000',
            'task' => 'required_unless:operation,add|integer|min:1',
        ]);
        $db = DB::connection('maint');
        $db->transaction(function () use ($db, $id, $data, $request) {
            $notice = $db->table('maint_items')->where('kind', 'notice')->whereNull('completed_at')->lockForUpdate()->find($id);
            abort_unless($notice, 404);
            $op = $data['operation'];
            if ($op === 'add') {
                Workflow::addTasks($id, Workflow::tasks($data['tasks']));

                return;
            }
            $task = $db->table('maint_items')->where('kind', 'todo')->where('id', $data['task']);
            if ($op === 'attach') {
                $task->whereNull('parent_id')->whereNull('completed_at');
            } else {
                $task->where('parent_id', $id);
            }
            $row = (clone $task)->lockForUpdate()->first();
            abort_unless($row, 404);
            if ($op !== 'attach') {
                Workflow::checkRevision($request, $row);
            }
            $fields = match ($op) {
                'assign' => Planning::fields(request(), false),
                'attach' => ['parent_id' => $id],
                'detach' => ['parent_id' => null],
                'finish' => ['completed_at' => now()],
                'reopen' => ['completed_at' => null],
            };
            $task->update($fields + ['updated_at' => now()]);
            if ($op === 'assign') {
                $assigned = $db->table('maint_items')->find($data['task']);
                MaintenanceJobs::queue($assigned, 'assigned', null, (string) now()->getTimestampMs(), 'team');
                Workflow::log($assigned->id, 'Assigned task', (string) $assigned->technician_id);
            }
            Workflow::log($id, 'Checklist ' . $op, '#' . $data['task']);
        });

        return redirect()->route('maint.items.notice')->withFragment('notice-' . $id);
    }

    /**
     * Display and manage maintenance templates.
     *
     * @param Request $request
     * @return View|RedirectResponse
     *
     * @since 0.0.1
     */
    public function templates(Request $request): View|RedirectResponse {
        Workflow::authorize($this->plugins);
        $db = DB::connection('maint');
        $table = $db->table('maint_templates');
        if ($request->isMethod('get')) {
            if ($request->has('edit') || $request->boolean('add')) {
                $editing = $request->has('edit') ? $table->find($request->integer('edit')) : null;
                abort_if($request->has('edit') && ! $editing, 404);

                return view('maint::template-form', compact('editing'));
            }

            return view('maint::templates', ['templates' => $table->orderBy('name')->get()]);
        }
        $id = $request->integer('id');
        $delete = $request->input('operation') === 'delete';
        $data = $request->validate($delete ? ['id' => 'required|integer|min:1', 'confirm' => 'accepted|required'] : [
            'name' => 'required|string|max:100|unique:maint.maint_templates,name,' . $id,
            'message' => 'required|string|max:4000',
            'minutes' => 'required|integer|min:1|max:525600',
            'tasks' => 'nullable|string|max:16000',
            'title' => 'nullable|string|max:160',
            'service' => 'nullable|string|max:160',
            'area' => 'nullable|string|max:200',
            'body' => 'nullable|string|max:2000',
            'impact' => 'nullable|in:' . implode(',', array_keys(ProgressController::IMPACTS)),
        ]);
        $db->transaction(function () use ($data, $table, $id, $delete, $request) {
            if ($id) {
                $row = (clone $table)->where('id', $id)->lockForUpdate()->first();
                abort_unless($row, 404);
                Workflow::checkRevision($request, $row);
                $table->where('id', $id);
            }
            if ($delete) {
                $table->delete();
                Workflow::log(null, 'Deleted template', $row->name);

                return;
            }
            Workflow::tasks($data['tasks'] ?? null);
            $fields = array_intersect_key($data, array_flip(['name', 'message', 'minutes', 'tasks']));
            $fields['draft'] = json_encode(array_intersect_key($data, array_flip(['title', 'service', 'area', 'body', 'impact'])), JSON_THROW_ON_ERROR);
            if ($id) {
                $table->update($fields);
            } else {
                $table->insert($fields);
            }
            Workflow::log(null, $id ? 'Edited template' : 'Created template', $data['name']);
        });

        return redirect()->route('maint.templates');
    }

    /**
     * Display the audit log for maintenance items.
     *
     * @param Request $request
     * @return View
     *
     * @since 0.0.1
     */
    public function audit(Request $request): View {
        Workflow::authorize($this->plugins);
        $id = $request->integer('item');
        $events = DB::connection('maint')->table('maint_audit')
            ->when($id, fn($q) => $q->where('item_id', $id))
            ->orderByDesc('id')->simplePaginate(50, ['*'], 'page', max(1, $request->integer('page')))->appends(['item' => $id]);

        return view('maint::audit', compact('events', 'id'));
    }
}
