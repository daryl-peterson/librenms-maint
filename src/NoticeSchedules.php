<?php

namespace DRP\Maint;

use App\Models\AlertSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use LibreNMS\Enum\MaintenanceBehavior;

/**
 * NoticeSchedules helper for attaching and matching maintenance schedules to notices.
 *
 * @package     librenms-maint
 * @author      Daryl Peterson <daryl.peterson@gmail.com>
 * @copyright   Copyright (c) 2026, Daryl Peterson
 * @license     https://opensource.org MIT License
 * @link        https://github.com/daryl-peterson/
 * @since       0.0.1
 */
final class NoticeSchedules {

    /**
     * Attach maintenance schedules to the given notices based on the provided devices.
     *
     * @param Collection $notices
     * @param Collection $devices
     * @return void
     *
     * @since 0.0.1
     */
    public static function attach(Collection $notices, Collection $devices): void {
        $expanded = collect();
        $devices = clone $devices;
        foreach ($notices as $notice) {
            $notice->targetsList = [];
            if (empty($notice->targets)) {
                $expanded->push($notice);
                continue;
            }
            $resolved = Targets::resolve(Targets::keys($notice), false);
            $notice->targetsList = $resolved['names'];
            unset($notice->targetsList[$notice->device_id]);
            $notice->incomplete = ! $resolved['complete'];
            $notice->parts = [];
            foreach ($resolved['devices'] as $id => $host) {
                $devices->put($id, $host);
                $part = (object) ['device_id' => $id, 'starts_at' => $notice->starts_at, 'ends_at' => $notice->ends_at];
                $notice->parts[] = $part;
                $expanded->push($part);
            }
        }
        self::matchDevices($expanded, $devices);
        foreach ($notices as $notice) {
            if (! isset($notice->parts)) {
                continue;
            }
            $notice->schedules = $notice->conflicts = [];
            $notice->expiring = false;
            $notice->verificationFailed = false;
            $notice->reminder = $notice->incomplete ? __('Some targets are unavailable or have no visible devices.') : null;
            foreach ($notice->parts as $part) {
                $notice->verificationFailed = $notice->verificationFailed || $part->verificationFailed;
                $notice->schedules += $part->schedules;
                $notice->conflicts += $part->conflicts;
                $notice->expiring = $notice->expiring || $part->expiring;
                if ($part->reminder) {
                    $notice->reminder ??= $devices[$part->device_id] . ' · ' . $part->reminder;
                }
            }
            unset($notice->parts);
        }
    }

    /**
     * Match the given notices to the provided devices and their maintenance schedules.
     *
     * @param Collection $notices
     * @param Collection $devices
     * @return void
     *
     * @since 0.0.1
     */
    private static function matchDevices(Collection $notices, Collection $devices): void {
        $windows = [];
        foreach ($notices as $notice) {
            $notice->schedules = $notice->conflicts = [];
            $notice->expiring = false;
            $notice->verificationFailed = false;
            if (! $devices->has($notice->device_id)) {
                $notice->reminder = __('No device could be verified. Check that all affected devices are assigned to a maintenance window.');
            } elseif (! $notice->starts_at || ! $notice->ends_at) {
                $notice->reminder = __('Edit the notice to set a maintenance window.');
            } else {
                $windows[] = [$notice, self::utc($notice->starts_at), self::utc($notice->ends_at)];
                $notice->reminder = __('Unable to verify maintenance. Check alert suppression before starting work.');
            }
        }
        if (! $windows) {
            return;
        }

        try {
            $targets = fn($query) => $query->select('devices.device_id', 'devices.location_id')
                ->whereIn('devices.device_id', $devices->keys());
            $schedules = AlertSchedule::query()
                ->where('start', '<=', max(array_column($windows, 2)))
                ->where('end', '>=', min(array_column($windows, 1)))
                ->with(['devices' => $targets, 'locations.devices' => $targets, 'deviceGroups.devices' => $targets])
                ->get();
            $byDevice = [];
            foreach ($schedules as $schedule) {
                if (! Gate::allows('view', $schedule)) {
                    continue;
                }
                $assigned = $schedule->devices->pluck('device_id')
                    ->concat($schedule->locations->flatMap(fn($location) => $location->devices->pluck('device_id')))
                    ->concat($schedule->deviceGroups->flatMap(fn($group) => $group->devices->pluck('device_id')));
                foreach ($assigned->unique() as $id) {
                    $byDevice[$id][] = $schedule;
                }
            }

            foreach ($windows as [$notice, $start, $stop]) {
                $notice->reminder = __('No maintenance window covers the entire notice. Schedule maintenance with Skip Alerts or Mute Alerts before work starts.');
                foreach ($byDevice[$notice->device_id] ?? [] as $schedule) {
                    $from = CarbonImmutable::parse($schedule->getRawOriginal('start'), 'UTC');
                    $to = CarbonImmutable::parse($schedule->getRawOriginal('end'), 'UTC');
                    if ($from >= $stop || $to <= $start) {
                        continue;
                    }
                    $now = CarbonImmutable::now('UTC');
                    if ($schedule->behavior !== MaintenanceBehavior::RunAlerts && $now >= $from && $now < $to) {
                        $expiry = $to;
                        if ($schedule->recurring) {
                            $expiry = $now->setTimeFrom($to);
                            if ($expiry <= $now) {
                                $expiry = $expiry->addDay();
                            }
                        }
                        if ($expiry <= $now->addMinutes(15) && self::covers($schedule, $now, $expiry)) {
                            $notice->expiring = true;
                        }
                    }
                    if (! self::covers($schedule, $start, $stop)) {
                        if (! $schedule->recurring || self::overlaps($schedule, max($from, $start), min($to, $stop))) {
                            $notice->conflicts[$schedule->schedule_id] = $schedule;
                        }
                        continue;
                    }
                    $notice->schedules[$schedule->schedule_id] = $schedule;
                    if ($schedule->behavior === MaintenanceBehavior::RunAlerts) {
                        $notice->reminder = __('This maintenance window still runs alerts. Check alert suppression.');
                    } elseif (count($notice->schedules) === 1) {
                        $notice->reminder = null;
                    }
                }
            }
        } catch (\Throwable) {
            foreach ($windows as [$notice]) {
                $notice->verificationFailed = true;
                $notice->reminder = __('Unable to verify maintenance. Check alert suppression before starting work.');
            }
        }
    }

    /**
     * Determine if the given schedule overlaps with the specified time range.
     *
     * @param AlertSchedule $schedule
     * @param CarbonImmutable $start
     * @param CarbonImmutable $stop
     * @return bool
     *
     * @since 0.0.1
     */
    private static function overlaps(AlertSchedule $schedule, CarbonImmutable $start, CarbonImmutable $stop): bool {
        $from = CarbonImmutable::parse($schedule->getRawOriginal('start'), 'UTC');
        $until = CarbonImmutable::parse($schedule->getRawOriginal('end'), 'UTC');
        for ($day = $start->subDay(); $day < $stop->addDay() && $day <= $start->addDays(8); $day = $day->addDay()) {
            $open = $day->setTimeFrom($from);
            $close = $day->setTimeFrom($until);
            if ($close < $open) {
                $close = $close->addDay();
            }
            if (self::covers($schedule, max($start, $open), min($stop, $close))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Convert the given date string to a UTC CarbonImmutable instance.
     *
     * @param string $date
     * @return CarbonImmutable
     *
     * @since 0.0.1
     */
    private static function utc(string $date): CarbonImmutable {
        return CarbonImmutable::parse($date, config('app.timezone'))->utc();
    }

    /**
     * Determine if the given schedule covers the specified time range.
     *
     * @param AlertSchedule $schedule
     * @param CarbonImmutable $start
     * @param CarbonImmutable $stop
     * @return bool
     *
     * @since 0.0.1
     */
    public static function covers(AlertSchedule $schedule, CarbonImmutable $start, CarbonImmutable $stop): bool {
        $from = CarbonImmutable::parse($schedule->getRawOriginal('start'), 'UTC');
        $until = CarbonImmutable::parse($schedule->getRawOriginal('end'), 'UTC');
        if ($start < $from || $stop > $until || $stop <= $start) {
            return false;
        }
        if (! $schedule->recurring) {
            return true;
        }

        // LibreNMS checks recurring times in UTC and the weekday in local time.
        $open = $start->setTimeFrom($from);
        $close = $start->setTimeFrom($until);
        if ($close < $open) {
            if ($start < $open) {
                $open = $open->subDay();
            } else {
                $close = $close->addDay();
            }
        }
        if ($start < $open || $stop > $close) {
            return false;
        }
        $days = $schedule->getRawOriginal('recurring_day');
        if ($days === null) {
            return true;
        }
        foreach ([$start, $stop->subSecond()] as $instant) {
            if (! in_array($instant->tz(config('app.timezone'))->format('N'), explode(',', $days), true)) {
                return false;
            }
        }

        return true;
    }
}
