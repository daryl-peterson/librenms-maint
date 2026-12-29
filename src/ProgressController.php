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

        return view('maint::progress', [
            'item' => $item, 'updates' => $updates, 'latest' => $updates->firstWhere('published', true),
            'states' => self::STATES,
        ]);
    }

    public function store(Request $request, int $id): RedirectResponse
    {
        $notice = $this->notice($id);
        $public = $request->input('audience') === 'public';
        $rules = ['audience' => 'required|in:public,internal', 'body' => 'required|string|max:2000'];
        if ($public) {
            $rules += self::WINDOW_RULES + [
                'title' => 'required|string|max:160',
                'status' => 'required|in:' . implode(',', array_keys(self::STATES)),
            ];
        }
        $fields = $request->validate($rules);
        unset($fields['audience']);
        if ($public) {
            foreach (['starts_at', 'ends_at'] as $date) {
                $fields[$date] = str_replace('T', ' ', $fields[$date]) . ':00';
            }
        }
        $db = $notice->getConnection();
        $db->transaction(function () use ($db, $notice, $id, $fields, $public) {
            abort_unless($notice->whereNull('completed_at')->lockForUpdate()->first(), 404);
            if ($public) {
                $notice->update(['starts_at' => $fields['starts_at'], 'ends_at' => $fields['ends_at'], 'updated_at' => now()]);
            }
            $db->table('maint_updates')->insert($fields + [
                'item_id' => $id, 'published' => $public, 'status' => 'internal', 'created_at' => now(),
            ]);
        });

        return redirect()->route('maint.progress.show', $id);
    }

    public function withdraw(int $id): RedirectResponse
    {
        $notice = $this->notice($id);
        $db = $notice->getConnection();
        $db->transaction(function () use ($db, $notice, $id) {
            abort_unless($notice->lockForUpdate()->first(), 404);
            $db->table('maint_updates')->where('item_id', $id)->update(['published' => false]);
        });

        return redirect()->route('maint.progress.show', $id);
    }
}
