<?php

namespace DRP\Maint;

use App\Models\AlertSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use LibreNMS\Interfaces\Plugins\PluginManagerInterface;

/**
 * Handle importing of maintenance schedules.
 *
 * @package     librenms-maint
 * @author      Daryl Peterson <daryl.peterson@gmail.com>
 * @copyright   Copyright (c) 2026, Daryl Peterson
 * @license     https://opensource.org MIT License
 * @link        https://github.com/daryl-peterson/
 * @since       0.0.1
 */
final class ScheduleImportController {
    /**
     * Handle the incoming request for importing maintenance schedules.
     *
     * @param Request $request
     * @param PluginManagerInterface $plugins
     * @return View|RedirectResponse
     *
     * @since 0.0.1
     */
    public function __invoke(Request $request, PluginManagerInterface $plugins): View|RedirectResponse {
        Gate::authorize('plugin.admin');
        abort_unless($plugins->pluginEnabled(PluginProvider::NAME), 404);
        abort_unless(MaintenanceDatabase::status() === MaintenanceDatabase::Ready, 503);
        Gate::authorize('viewAny', AlertSchedule::class);
        $post = $request->isMethod('post');
        $fields = $request->validate(['schedule_id' => ($post ? 'required' : 'nullable') . '|integer|min:1']
            + ($post ? ['device_id' => 'required|integer|min:1'] + ProgressController::WINDOW_RULES : []));
        $upcoming = AlertSchedule::query()->where('end', '>', now('UTC'))->orderBy('start');
        $schedule = $devices = $window = null;
        if (isset($fields['schedule_id'])) {
            $schedule = (clone $upcoming)->findOrFail($fields['schedule_id']);
            Gate::authorize('view', $schedule);
            $schedule->load(['devices', 'deviceGroups.devices', 'locations.devices']);
            $devices = $schedule->devices->toBase()
                ->concat($schedule->deviceGroups->flatMap->devices)
                ->concat($schedule->locations->flatMap->devices)
                ->unique('device_id')->filter(fn($device) => Gate::allows('view', $device))
                ->sortBy('hostname')->pluck('hostname', 'device_id');
            $window = self::nextWindow($schedule);
            if ($post) {
                $start = CarbonImmutable::parse($fields['starts_at'], config('app.timezone'))->utc();
                $end = CarbonImmutable::parse($fields['ends_at'], config('app.timezone'))->utc();
                if (
                    ! $devices->has($fields['device_id']) || $end <= now('UTC')
                    || ! NoticeSchedules::covers($schedule, $start, $end)
                ) {
                    throw ValidationException::withMessages(['schedule_id' => __('Choose an assigned device and a current or future window covered by this schedule.')]);
                }

                $key = [
                    'kind' => 'notice',
                    'device_id' => $fields['device_id'],
                    'starts_at' => $start->tz(config('app.timezone'))->toDateTimeString(),
                    'ends_at' => $end->tz(config('app.timezone'))->toDateTimeString(),
                ];
                $items = DB::connection('maint')->table('maint_items');
                if ((clone $items)->where($key)->whereNull('completed_at')->exists()) {
                    throw ValidationException::withMessages(['schedule_id' => __('An open notice already exists for that device and window.')]);
                }
                $id = $items->getConnection()->transaction(function () use ($items, $key, $schedule) {
                    $id = $items->insertGetId($key + [
                        'title' => __('Scheduled maintenance'),
                        'schedule_id' => $schedule->schedule_id,
                        'message' => __('LibreNMS maintenance') . ' #' . $schedule->schedule_id . ' · ' . $schedule->title,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    Workflow::log($id, 'Imported schedule', '#' . $schedule->schedule_id);

                    return $id;
                });

                return redirect()->route('maint.items.notice')->withFragment('notice-' . $id);
            }
        }
        $schedules = $upcoming->get()->filter(fn($entry) => Gate::allows('view', $entry));

        return view('maint::import', compact('schedules', 'schedule', 'devices', 'window'));
    }

    /**
     * Determine the next maintenance window for a given schedule.
     *
     * @param AlertSchedule $schedule
     * @return array|null
     *
     * @since 0.0.1
     */
    private static function nextWindow(AlertSchedule $schedule): ?array {
        $zone = config('app.timezone');
        $from = CarbonImmutable::parse($schedule->getRawOriginal('start'), 'UTC');
        $until = CarbonImmutable::parse($schedule->getRawOriginal('end'), 'UTC');
        if (! $schedule->recurring) {
            return [$from->tz($zone), $until->tz($zone)];
        }

        $now = CarbonImmutable::now('UTC');
        $day = max($now, $from)->subDay();
        for ($i = 0; $i < 9; $i++, $day = $day->addDay()) {
            $start = $day->setTimeFrom($from);
            $end = $day->setTimeFrom($until);
            if ($end < $start) {
                $end = $end->addDay();
            }
            if ($end > $now && NoticeSchedules::covers($schedule, $start, $end)) {
                return [$start->tz($zone), $end->tz($zone)];
            }
        }

        return null;
    }
}
