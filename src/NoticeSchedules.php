<?php

namespace DRP\Maint;

use App\Models\AlertSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use LibreNMS\Enum\MaintenanceBehavior;

final class NoticeSchedules
{
    // Resolve links on read so later assignments, changes and deletions are reflected.
    public static function attach(Collection $notices, Collection $devices): void
    {
        $windows = [];
        foreach ($notices as $notice) {
            $notice->schedules = [];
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
            $targets = fn ($query) => $query->select('devices.device_id', 'devices.location_id')
                ->whereIn('devices.device_id', $devices->keys());
            $schedules = AlertSchedule::query()
                ->where('start', '<=', max(array_column($windows, 1)))
                ->where('end', '>=', min(array_column($windows, 2)))
                ->with(['devices' => $targets, 'locations.devices' => $targets, 'deviceGroups.devices' => $targets])
                ->get();
            $byDevice = [];
            foreach ($schedules as $schedule) {
                if (! Gate::allows('view', $schedule)) {
                    continue;
                }
                $assigned = $schedule->devices->pluck('device_id')
                    ->concat($schedule->locations->flatMap(fn ($location) => $location->devices->pluck('device_id')))
                    ->concat($schedule->deviceGroups->flatMap(fn ($group) => $group->devices->pluck('device_id')));
                foreach ($assigned->unique() as $id) {
                    $byDevice[$id][] = $schedule;
                }
            }

            foreach ($windows as [$notice, $start, $stop]) {
                $notice->reminder = __('No maintenance window covers the entire notice. Schedule maintenance with Skip Alerts or Mute Alerts before work starts.');
                foreach ($byDevice[$notice->device_id] ?? [] as $schedule) {
                    if (! self::covers($schedule, $start, $stop)) {
                        continue;
                    }
                    $notice->schedules[] = $schedule;
                    if ($schedule->behavior === MaintenanceBehavior::RunAlerts) {
                        $notice->reminder = __('This maintenance window still runs alerts. Check alert suppression.');
                    } elseif (count($notice->schedules) === 1) {
                        $notice->reminder = null;
                    }
                }
            }
        } catch (\Throwable) {
            foreach ($windows as [$notice]) {
                $notice->reminder = __('Unable to verify maintenance. Check alert suppression before starting work.');
            }
        }
    }

    private static function utc(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date, config('app.timezone'))->utc();
    }

    private static function covers(AlertSchedule $schedule, CarbonImmutable $start, CarbonImmutable $stop): bool
    {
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
