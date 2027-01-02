<?php

namespace DRP\Maint;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Illuminate\Http\Response;
use LibreNMS\Interfaces\Plugins\PluginManagerInterface;

/**
 * CalendarController handles the display and filtering of maintenance calendar events.
 *
 * @package     librenms-maint
 * @author      Daryl Peterson <daryl.peterson@gmail.com>
 * @copyright   Copyright (c) 2026, Daryl Peterson
 * @license     https://opensource.org MIT License
 * @link        https://github.com/daryl-peterson/
 * @since       0.0.1
 */
final class CalendarController {
    public function __invoke(Request $request, PluginManagerInterface $plugins): View|Response {
        Workflow::authorize($plugins);
        $filters = $request->validate([
            'date' => 'nullable|date_format:Y-m-d',
            'mode' => 'in:month,week,agenda',
            'device' => 'nullable|string|max:100',
            'location' => 'nullable|string|max:100',
            'technician' => 'nullable|integer',
            'status' => 'nullable|string|max:20',
        ]);
        $filters = ViewPreferences::filters($request, 'calendar', $filters);
        $now = CarbonImmutable::now(config('app.timezone'));
        $date = CarbonImmutable::parse($filters['date'] ?? $now, config('app.timezone'))->startOfDay();
        $mode = $filters['mode'] ?? 'month';
        $first = match ($mode) {
            'month' => $date->startOfMonth()->startOfWeek(1),
            'week' => $date->startOfWeek(1),
            default => $date,
        };
        $last = match ($mode) {
            'month' => $date->endOfMonth()->endOfWeek(0)->startOfDay()->addDay(),
            'week' => $first->addWeek(),
            default => $first->addDays(30),
        };
        $shift = fn($n) => match ($mode) {
            'month' => $date->addMonthsNoOverflow($n),
            'week' => $date->addWeeks($n),
            default => $date->addDays(30 * $n),
        };
        $db = DB::connection('maint');
        $rows = $db->table('maint_items')->where('kind', 'notice')->where('starts_at', '<', $last)
            ->where('ends_at', '>', $first)->orderBy('starts_at')->get();
        $updates = $db->table('maint_updates')->whereIn('item_id', $rows->pluck('id'))->where('published', true)
            ->latest('id')->get()->unique('item_id')->keyBy('item_id');
        $teams = Planning::users();
        $states = ProgressController::LABELS + ['overdue' => 'Overdue'];
        $days = [];
        $events = [];
        for ($day = $first; $day < $last; $day = $day->addDay()) {
            $days[$day->toDateString()] = [];
        }
        foreach ($rows as $row) {
            $row->revision = Workflow::revision($row, $updates->get($row->id));
        }
        NoticeSchedules::attach($rows, ItemDevices::visibleNames($rows));
        foreach ($rows as $row) {
            $row->latest = $updates->get($row->id);
            $row->state = Planning::status($row);
            $row->team = Planning::team($row);
            $row->overlap = ! empty($row->conflicts) || count($row->schedules) > 1;
            $keys = Targets::keys($row);
            $row->members = $keys ? Targets::resolve($keys, false)['devices'] : [];
            foreach ($events as $other) {
                if ($other->ends_at > $row->starts_at && array_intersect_key($row->members, $other->members)) {
                    $other->overlap = $row->overlap = true;
                }
            }
            $events[] = $row;
        }
        $export = [];
        foreach ($events as $row) {
            if ((! empty($filters['status']) && $filters['status'] !== $row->state)
                || (! empty($filters['technician']) && ! in_array((int) $filters['technician'], $row->team, true))
                || (! empty($filters['device']) && ! collect($row->members)->contains(fn($host) => stripos($host, $filters['device']) !== false))
            ) {
                continue;
            }
            if (! empty($filters['location']) && ! \App\Models\Device::whereKey(array_keys($row->members))
                ->whereHas('location', fn($query) => $query->where('location', 'like', '%' . $filters['location'] . '%'))->exists()) {
                continue;
            }
            $row->url = route('maint.progress.show', $row->id);
            $row->key = 'internal-' . $row->id;
            $row->title ??= "Maintenance #$row->id";
            $export[] = $row;
            foreach ($days as $key => $_) {
                if (
                    $key >= substr($row->starts_at, 0, 10) && $key . ' 00:00:00' < $row->ends_at
                    && ($mode !== 'agenda' || $key === max($first->toDateString(), substr($row->starts_at, 0, 10)))
                ) {
                    $days[$key][] = $row;
                }
            }
        }
        if ($request->boolean('ics')) {
            return CalendarFile::download($export);
        }

        return view('maint::calendar', compact('filters', 'days', 'states', 'teams', 'date', 'mode', 'shift', 'now', 'first', 'last'));
    }
}
