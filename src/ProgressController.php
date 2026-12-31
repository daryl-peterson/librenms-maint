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
        Workflow::attach(collect([$item]));
        $updates = DB::connection('maint')->table('maint_updates')->where('item_id', $id)->latest('id')->get();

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
        $rules = ['audience' => 'required|in:public,internal,complete,preview,preview-complete', 'body' => 'required|string|max:2000'];
        if ($public) {
            $rules += self::WINDOW_RULES + [
                'restoration_at' => 'nullable|date_format:Y-m-d\TH:i|after:starts_at',
                'impact' => 'nullable|string|in:' . implode(',', array_keys(self::IMPACTS)),
                'status' => 'required|in:' . implode(',', array_keys(self::STATES)),
            ];
        }
        $fields = $request->validate($rules);
        unset($fields['audience']);
        if ($public) {
            if ($complete) {
                $fields['status'] = 'completed';
            }
            if (! empty($fields['restoration_at'])) {
                $fields['restoration_at'] = str_replace('T', ' ', $fields['restoration_at']) . ':00';
            }
            foreach (['starts_at', 'ends_at'] as $date) {
                $fields[$date] = str_replace('T', ' ', $fields[$date]) . ':00';
            }
        }
        if ($preview) {
            $item = $notice->whereNull('completed_at')->first();
            abort_unless($item, 404);
            $fields += self::publicDetails($item);
            $events = DB::connection('maint')->table('maint_updates')->where('item_id', $id)
                ->where('published', true)->latest('id')->get();
            $events->prepend((object) ($fields + ['impact' => null, 'created_at' => now()->toDateTimeString(),
                'completed_at' => $complete ? now()->toDateTimeString() : null]));
            $section = $complete ? 'Completed' : ($fields['status'] === 'scheduled' ? 'Scheduled' : 'In progress');
            $branding = Branding::display($this->plugins->getSettings(PluginProvider::NAME));
            $html = view('maint::public', $branding + [
                'preview' => true, 'groups' => collect([$section => collect([$events])]), 'states' => self::LABELS,
            ])->render();

            return new \Illuminate\Http\Response($html, 200, ['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex']);
        }
        $db = $notice->getConnection();
        $db->transaction(function () use ($db, $notice, $id, $fields, $public, $request, $complete) {
            $item = $notice->whereNull('completed_at')->lockForUpdate()->first();
            abort_unless($item, 404);
            if ($complete) {
                Workflow::checkClose($id, $request);
            }
            if ($public) {
                $fields += self::publicDetails($item);
                $notice->update([
                    'starts_at' => $fields['starts_at'], 'ends_at' => $fields['ends_at'], 'updated_at' => now(),
                    'completed_at' => $fields['status'] === 'completed' ? now() : null,
                ]);
            }
            Workflow::log($id, $public ? ($complete ? 'Published and closed' : 'Published update') : 'Added internal note',
                $public ? $fields['status'] . ' · ' . ($fields['impact'] ?? '') . ' · ' . $fields['ends_at'] : '');
            $db->table('maint_updates')->insert($fields + [
                'item_id' => $id, 'published' => $public, 'status' => 'internal', 'created_at' => now(),
            ]);
            if ($public) {
                MaintenanceJobs::published($id, $complete);
                if ($complete) {
                    NativeController::endOnClose($id, $request, $this->plugins);
                }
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
            abort_unless($notice->lockForUpdate()->first(), 404);
            Planning::removePending($id);
            Workflow::log($id, 'Withdrew public updates');
            $db->table('maint_updates')->where('item_id', $id)->update(['published' => false]);
        });

        return redirect()->route('maint.progress.show', $id);
    }
}
