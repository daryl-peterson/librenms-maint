<?php

namespace DRP\Maint;

use App\Models\AlertSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\{DB, Gate};
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use LibreNMS\Enum\MaintenanceBehavior;
use LibreNMS\Interfaces\Plugins\PluginManagerInterface;

/**
 * Native controller for handling maintenance notices.
 *
 * @package     librenms-maint
 * @author      Daryl Peterson <daryl.peterson@gmail.com>
 * @copyright   Copyright (c) 2026, Daryl Peterson
 * @license     https://opensource.org MIT License
 * @link        https://github.com/daryl-peterson/
 * @since       0.0.1
 */
final class NativeController {

    /**
     * Handle the maintenance notice request.
     *
     * @param Request $request
     * @param int $id
     * @param PluginManagerInterface $plugins
     * @return View|RedirectResponse
     *
     * @since 0.0.1
     */
    public function __invoke(Request $request, int $id, PluginManagerInterface $plugins): View|RedirectResponse {
        Workflow::authorize($plugins);
        Gate::authorize('viewAny', AlertSchedule::class);
        $db = DB::connection('maint');
        $items = $db->table('maint_items')->where('kind', 'notice')->where('id', $id);
        if ($request->isMethod('get')) {
            $item = $items->first();
            abort_unless($item, 404);
            $devices = ItemDevices::visibleNames(collect([$item]));
            NoticeSchedules::attach(collect([$item]), $devices);
            $linked = $item->schedule_id ? AlertSchedule::find($item->schedule_id) : null;
            if ($linked) {
                Gate::authorize('view', $linked);
            }

            $revision = self::revision($item, $linked);
            $upcoming = [];
            if ($linked && ! $linked->recurring && ! $item->completed_at && $item->ends_at) {
                $extension = clone $item;
                $extension->starts_at = $item->ends_at;
                $extension->ends_at = CarbonImmutable::parse($item->ends_at, config('app.timezone'))->addHour()->toDateTimeString();
                NoticeSchedules::attach(collect([$extension]), $devices);
                $upcoming = $extension->schedules + $extension->conflicts;
            }

            return view('maint::native', compact('item', 'devices', 'linked', 'revision', 'upcoming'));
        }

        $data = $request->validate([
            'operation' => 'required|in:create,extend,end',
            'confirm' => 'required|accepted',
            'revision' => 'required|string|size:64',
            'title' => 'required_if:operation,create|string|max:255',
            'behavior' => 'required_if:operation,create|integer|in:1,2,3',
            'minutes' => 'required_if:operation,extend|integer|in:15,30,60',
        ]);

        $db->transaction(function () use ($items, $data, $id, $request) {
            $item = (clone $items)->lockForUpdate()->first();
            abort_unless($item, 404);
            $op = $data['operation'];
            if ($op === 'extend' && $item->review && !MaintenanceJobs::latest($id)) {
                self::reject('Publish the approved plan before extending its schedule.');
            }
            if ($op === 'create') {
                Gate::authorize('create', AlertSchedule::class);
            }
            $targets = Targets::resolve(Targets::keys($item));
            if (! $targets['devices'] || ! $item->starts_at || ! $item->ends_at) {
                self::reject('Assign at least one device and a valid maintenance window first.');
            }
            $start = CarbonImmutable::parse($item->starts_at, config('app.timezone'));
            $end = CarbonImmutable::parse($item->ends_at, config('app.timezone'));
            if ($end <= now() || ($item->completed_at && $op !== 'end')) {
                self::reject('This window has ended or the notice is closed.');
            }
            if ($op !== 'end') {
                $window = clone $item;
                if ($op === 'extend') {
                    $window->starts_at = $item->ends_at;
                    $end = $end->addMinutes((int) $data['minutes']);
                    $window->ends_at = $end->toDateTimeString();
                }
                NoticeSchedules::attach(collect([$window]), collect($targets['devices']));
                if ($window->verificationFailed) {
                    self::reject('Could not verify existing schedules.');
                }
                if (($window->conflicts || $window->schedules) && ! $request->boolean('overlap')) {
                    self::reject('Another schedule overlaps this period. Review the schedules and acknowledge the overlap.');
                }
            }

            DB::transaction(function () use ($data, $items, $item, $id, $targets, $op, $start, $end) {
                $linked = $item->schedule_id ? AlertSchedule::lockForUpdate()->findOrFail($item->schedule_id) : null;
                if ($data['revision'] !== self::revision($item, $linked)) {
                    self::reject('This notice or schedule changed. Review it again before confirming.');
                }
                if ($op === 'create') {
                    if ($item->schedule_id) {
                        self::reject('This notice already has a linked schedule.');
                    }
                    $schedule = new AlertSchedule();
                    $schedule->title = $data['title'];
                    $schedule->notes = '';
                    $schedule->behavior = MaintenanceBehavior::from((int) $data['behavior']);
                    $schedule->recurring = 0;
                    $schedule->recurring_day = null;
                    $schedule->start = $start;
                    $schedule->end = $end;
                    $schedule->saveOrFail();
                    foreach ($targets['sets'] as $relation => $ids) {
                        $schedule->$relation()->sync($ids);
                    }
                    $items->update(['schedule_id' => $schedule->schedule_id, 'updated_at' => now()]);
                } else {
                    if (! $linked) {
                        self::reject('No linked schedule.');
                    }
                    $schedule = $linked;
                    Gate::authorize('view', $schedule);
                    Gate::authorize('update', $schedule);
                    if (
                        $schedule->recurring || ! $schedule->start->equalTo($start)
                        || ! $schedule->end->equalTo(CarbonImmutable::parse($item->ends_at, config('app.timezone')))
                    ) {
                        self::reject('The schedule is recurring or its dates differ. Review it in LibreNMS.');
                    }
                    foreach ($targets['sets'] as $relation => $ids) {
                        $actual = $schedule->$relation()->get()->modelKeys();
                        sort($actual);
                        sort($ids);
                        if ($actual != $ids) {
                            self::reject('Assignments differ. Review the schedule in LibreNMS.');
                        }
                    }
                    if ($op === 'end' && (! $item->completed_at || $start >= now())) {
                        self::reject('Only an active schedule for a closed notice can be ended.');
                    }
                    $schedule->end = $op === 'end' ? now() : $end;
                    $schedule->saveOrFail();
                    if ($op === 'extend') {
                        $items->update(['ends_at' => $end->toDateTimeString(), 'updated_at' => now()]);
                    }
                }
                Workflow::log($id, 'Schedule ' . $op, '#' . $schedule->schedule_id . ' · ' . $schedule->behavior->name . ' · ' . $schedule->end);
            });
        });

        return redirect()->route('maint.native', $id)->with('maint_success', __('Schedule saved. Publish any customer-facing changes through Progress.'));
    }

    /**
     * End the maintenance schedule when the notice is closed.
     *
     * @param int $id
     * @param Request $request
     * @param PluginManagerInterface $plugins
     * @return void
     *
     * @since 0.0.1
     */
    public static function endOnClose(int $id, Request $request, PluginManagerInterface $plugins): void {
        if (! $request->boolean('end_native') || ! AutomationController::settings()['end']) {
            return;
        }
        $item = DB::connection('maint')->table('maint_items')->find($id);
        if (! $item->schedule_id) {
            return;
        }
        $linked = AlertSchedule::findOrFail($item->schedule_id);
        $action = Request::create('/', 'POST', [
            'operation' => 'end',
            'confirm' => 1,
            'revision' => self::revision($item, $linked),
        ]);
        (new self())($action, $id, $plugins);
    }

    /**
     * Generate a revision hash for the maintenance item and linked schedule.
     *
     * @param object $item
     * @param AlertSchedule|null $linked
     * @return string
     *
     * @since 0.0.1
     */
    private static function revision(object $item, ?AlertSchedule $linked): string {
        return hash('sha256', serialize([
            $item->id,
            $item->schedule_id,
            $item->device_id,
            $item->targets,
            $item->starts_at,
            $item->ends_at,
            $item->completed_at,
            $item->message,
            $linked?->getAttributes(),
        ]));
    }

    /**
     * Reject the maintenance schedule operation with a validation error.
     *
     * @param string $reason
     * @return never
     *
     * @since 0.0.1
     */
    private static function reject(string $reason): never {
        throw ValidationException::withMessages(['schedule' => __($reason)]);
    }
}
