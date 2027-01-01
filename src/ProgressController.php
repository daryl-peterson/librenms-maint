<?php

namespace DRP\Maint;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use LibreNMS\Interfaces\Plugins\PluginManagerInterface;

final class ProgressController
{
    public const WINDOW_RULES = [
        'starts_at' => 'required|date_format:Y-m-d\TH:i',
        'ends_at' => 'required|date_format:Y-m-d\TH:i|after:starts_at',
    ];

    public const STATES = ['scheduled' => 'Scheduled', 'working' => 'In progress', 'delayed' => 'Delayed', 'checking' => 'Verifying service'];

    public const LABELS = self::STATES + ['completed' => 'Completed'];
    public const IMPACTS = [
        'none' => 'No impact', 'degraded' => 'Degraded service',
        'intermittent' => 'Intermittent connectivity', 'outage' => 'Outage',
    ];

    public static function overdue(object $item): bool
    {
        return ! $item->completed_at && $item->ends_at
            && now(config('app.timezone'))->toDateTimeString() > $item->ends_at;
    }

    public function __construct(private PluginManagerInterface $plugins)
    {
    }

    private function notice(int $id): Builder
    {
        Gate::authorize('plugin.admin');
        abort_unless($this->plugins->pluginEnabled(PluginProvider::NAME), 404);
        abort_unless(MaintenanceDatabase::status() === MaintenanceDatabase::Ready, 503);

        return DB::connection('maint')->table('maint_items')->where('kind', 'notice')->where('id', $id);
    }

    public function show(int $id): View
    {
        $item = $this->notice($id)->first();
        abort_unless($item, 404);
        $updates = DB::connection('maint')->table('maint_updates')->where('item_id', $id)->latest('id')->get();

        $item->revision = Workflow::revision($item, $updates->firstWhere('published', true));
        Workflow::attach(collect([$item]));

        return view('maint::progress', [
            'item' => $item, 'updates' => $updates, 'latest' => $updates->firstWhere('published', true),
            'technicians' => Planning::users(),
            'availableTasks' => DB::connection('maint')->table('maint_items')->where('kind', 'todo')->whereNull('completed_at')->whereNull('parent_id')->get(),
            'states' => self::LABELS,
        ]);
    }

    public function store(Request $request, int $id): RedirectResponse|\Illuminate\Http\Response
    {
        $notice = $this->notice($id);
        $complete = $request->input('audience') === 'complete' || $request->input('audience') === 'preview-complete';
        $preview = in_array($request->input('audience'), ['preview', 'preview-complete'], true);
        $public = $preview || $complete || $request->input('audience') === 'public';
        $request->validate(['audience' => 'required|in:public,internal,complete,preview,preview-complete']);
        if ($public) {
            $fields = $request->validate(self::WINDOW_RULES) + NoticePublication::customerFields($request);
            if ($complete) {
                $fields['status'] = 'completed';
            }
            foreach (['starts_at', 'ends_at'] as $date) {
                $fields[$date] = str_replace('T', ' ', $fields[$date]) . ':00';
            }
        } else {
            $fields = $request->validate(['body' => 'required|string|max:2000']);
        }
        if ($preview) {
            $item = $notice->whereNull('completed_at')->first();
            abort_unless($item, 404);

            Workflow::checkRevision($request, $item, MaintenanceJobs::latest($id));
            PlanController::checkPublication($item, array_intersect_key($fields, self::WINDOW_RULES));

            return NoticePublication::preview($this->plugins, $id, $fields + self::publicDetails($item));
        }
        $db = $notice->getConnection();
        $db->transaction(function () use ($db, $notice, $id, $fields, $public, $request, $complete) {
            $item = $notice->whereNull('completed_at')->lockForUpdate()->first();
            abort_unless($item, 404);
            if ($public) {
                Workflow::checkRevision($request, $item, MaintenanceJobs::latest($id));
                PlanController::checkPublication($item, array_intersect_key($fields, self::WINDOW_RULES));
            }
            if ($complete) {
                Workflow::checkClose($id, $request);
            }
            if (!$public) {
                Workflow::log($id, 'Added internal note');
                $db->table('maint_updates')->insert($fields + [
                    'item_id' => $id, 'published' => false, 'status' => 'internal', 'created_at' => now(),
                ]);

                return;
            }
            $notice->update([
                'draft' => null, 'starts_at' => $fields['starts_at'], 'ends_at' => $fields['ends_at'], 'updated_at' => now(),
                'completed_at' => $complete ? now() : null,
            ]);
            NoticePublication::publish($id, $fields + self::publicDetails($item));
            if ($complete) {
                NativeController::endOnClose($id, $request, $this->plugins);
            }
        });

        if ($complete) {
            if ($db->table('maint_items')->where('id', $id)->value('schedule_id')) {
                return redirect()->route('maint.native', $id);
            }

            return redirect()->route('maint.items.history');
        }
        if ($request->boolean('quick')) {
            return redirect()->route('maint.items.notice')->withFragment('notice-' . $id);
        }

        return redirect()->route('maint.progress.show', $id);
    }

    private static function publicDetails(object $item): array
    {
        return ['title' => $item->title, 'service' => $item->service, 'area' => $item->area];
    }

    public function withdraw(int $id): RedirectResponse
    {
        $notice = $this->notice($id);
        $db = $notice->getConnection();
        $db->transaction(function () use ($db, $notice, $id) {
            $item = (clone $notice)->lockForUpdate()->first();
            abort_unless($item, 404);
            if ($item->review) {
                $notice->update(['review' => 'pending', 'requested_by' => request()->user()->getAuthIdentifier()]);
            }
            Planning::removePending($id);
            Workflow::log($id, 'Withdrew public updates');
            $db->table('maint_updates')->where('item_id', $id)->update(['published' => false]);
        });

        return redirect()->route('maint.progress.show', $id);
    }
}
