<?php

namespace DRP\Maint;

use Carbon\CarbonImmutable;
use Illuminate\Http\{Request, RedirectResponse};
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LibreNMS\Interfaces\Plugins\PluginManagerInterface;

/**
 * Controller for handling maintenance plan actions.
 *
 * @package     librenms-maint
 * @author      Daryl Peterson <daryl.peterson@gmail.com>
 * @copyright   Copyright (c) 2026, Daryl Peterson
 * @license     https://opensource.org MIT License
 * @link        https://github.com/daryl-peterson/
 * @since       0.0.1
 */
final class PlanController {
    /**
     * Check if the given maintenance plan item is ready for publication.
     *
     * @param object $item
     * @param array $fields
     * @return void
     *
     * @since 0.0.1
     */
    public static function checkPublication(object $item, array $fields): void {
        if (!$item->review || MaintenanceJobs::latest($item->id)) {
            return;
        }
        if ($item->review !== 'approved' || self::changed($item, $fields)) {
            throw ValidationException::withMessages(['review' => __('Save the plan and obtain approval before publishing.')]);
        }
    }

    /**
     * Determine if the given maintenance plan item has changed based on the provided fields.
     *
     * @param object $item
     * @param array $fields
     * @return bool
     *
     * @since 0.0.1
     */
    public static function changed(object $item, array $fields): bool {
        foreach (['title', 'service', 'area', 'starts_at', 'ends_at', 'device_id', 'device_label', 'targets', 'message'] as $key) {
            if (array_key_exists($key, $fields) && (string) $fields[$key] !== (string) $item->$key) {
                return true;
            }
        }

        return false;
    }

    /**
     * Handle the incoming request for a maintenance plan action.
     *
     * @param Request $request
     * @param int $id
     * @param PluginManagerInterface $plugins
     * @return RedirectResponse
     *
     * @since 0.0.1
     */
    public function __invoke(Request $request, int $id, PluginManagerInterface $plugins): RedirectResponse {
        Workflow::authorize($plugins);
        $data = $request->validate([
            'action' => 'required|in:repeat,request,approve,reject',
            'frequency' => 'required_if:action,repeat|in:daily,weekly,monthly',
            'copies' => 'required_if:action,repeat|integer|min:1|max:24',
            'reason' => 'required_if:action,reject|nullable|string|max:250',
        ]);
        $actor = (int) $request->user()->getAuthIdentifier();
        abort_unless($actor > 0, 403);
        $db = DB::connection('maint');
        $message = $db->transaction(function () use ($db, $request, $id, $data, $actor) {
            $items = $db->table('maint_items')->where('kind', 'notice')->whereNull('completed_at')->where('id', $id);
            $item = (clone $items)->lockForUpdate()->first();
            abort_unless($item, 404);
            $latest = MaintenanceJobs::latest($id);
            Workflow::checkRevision($request, $item, $latest);
            if ($data['action'] === 'repeat') {
                $this->repeat($item, $data['frequency'], (int) $data['copies']);
                // Invalidate the submitted revision even for a same-second repeat.
                $items->update(['updated_at' => max(now()->toDateTimeString(), CarbonImmutable::parse($item->updated_at)->addSecond()->toDateTimeString())]);

                return __('Created :count private notices. Review their alert schedules.', ['count' => $data['copies']]);
            }
            abort_if($latest, 409);
            if ($data['action'] === 'request') {
                abort_if(in_array($item->review, ['pending', 'approved'], true), 409);
                $state = 'pending';
            } else {
                abort_unless($item->review === 'pending' && $actor !== (int) $item->requested_by, 403);
                $state = $data['action'] === 'approve' ? 'approved' : 'rejected';
            }
            $items->update(['review' => $state, 'requested_by' => $state === 'pending' ? $actor : $item->requested_by, 'updated_at' => now()]);
            Workflow::log($id, 'Plan ' . $state, $data['reason'] ?? '');

            return __('Plan review') . ' · ' . $state;
        });

        return redirect()->route('maint.items.notice')->with('maint_notice_saved', $message);
    }

    /**
     * Repeat a maintenance plan item according to the specified frequency and number of copies.
     *
     * @param object $item
     * @param string $frequency
     * @param int $copies
     * @return void
     *
     * @throws ValidationException
     *
     * @since 0.0.1
     */
    private function repeat(object $item, string $frequency, int $copies): void {
        $db = DB::connection('maint');
        $items = $db->table('maint_items');
        if (!$item->starts_at || !$item->ends_at || $item->ends_at <= $item->starts_at) {
            throw ValidationException::withMessages(['copies' => __('Set a valid maintenance window first.')]);
        }
        Targets::resolve(Targets::keys($item));
        $start = CarbonImmutable::parse($item->starts_at, config('app.timezone'));
        $duration = CarbonImmutable::parse($item->ends_at, config('app.timezone'))->timestamp - $start->timestamp;
        $tasks = (clone $items)->where('parent_id', $item->id)->where('kind', 'todo')->orderBy('id')->get(['title', 'message'])->all();
        $base = array_intersect_key((array) $item, array_flip([
            'kind',
            'title',
            'message',
            'service',
            'area',
            'device_id',
            'device_label',
            'targets',
            'technician_id',
            'supporting'
        ]));
        $last = $item->ends_at;
        for ($i = 1; $i <= $copies; $i++) {
            $next = match ($frequency) {
                'daily' => $start->addDays($i),
                'weekly' => $start->addWeeks($i),
                'monthly' => $start->addMonthsNoOverflow($i),
            };
            if ($duration <= 0 || $next->toDateTimeString() < $last || $next->format('H:i') !== $start->format('H:i')) {
                throw ValidationException::withMessages(['copies' => __('The series overlaps or crosses a missing local time. Choose another window.')]);
            }
            $last = $next->addRealSeconds($duration)->toDateTimeString();
            if ($last <= $next->toDateTimeString()) {
                throw ValidationException::withMessages(['copies' => __('Choose a window outside the repeated hour.')]);
            }
            $id = $items->insertGetId($base + [
                'starts_at' => $next,
                'ends_at' => $last,
                'created_at' => now(),
                'updated_at' => now()
            ]);
            Workflow::addTasks($id, $tasks);
            Workflow::log($id, 'Recurring notice', '#' . $item->id);
        }
        Workflow::log($item->id, 'Created recurring notices', "$copies $frequency");
    }
}
