<?php

namespace DRP\Maint;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use LibreNMS\Interfaces\Plugins\PluginManagerInterface;

/**
 * Handle reporting for maintenance history.
 *
 * @package     librenms-maint
 * @author      Daryl Peterson <daryl.peterson@gmail.com>
 * @copyright   Copyright (c) 2026, Daryl Peterson
 * @license     https://opensource.org MIT License
 * @link        https://github.com/daryl-peterson/
 * @since       0.0.1
 */
final class ReportController {
    /**
     * Handle the incoming request for maintenance history reports.
     *
     * @param Request $request
     * @param PluginManagerInterface $plugins
     *
     *
     * @since 0.0.1
     */
    public function __invoke(Request $request, PluginManagerInterface $plugins) {
        Workflow::authorize($plugins);
        $filters = $request->validate(['from' => 'nullable|date_format:Y-m-d', 'until' => 'nullable|date_format:Y-m-d']);
        $rows = DB::connection('maint')->table('maint_items')->whereNotNull('completed_at')
            ->when($filters['from'] ?? null, fn($q, $date) => $q->where('completed_at', '>=', $date . ' 00:00:00'))
            ->when($filters['until'] ?? null, fn($q, $date) => $q->where('completed_at', '<=', $date . ' 23:59:59'))
            ->orderByDesc('completed_at')->orderByDesc('id')
            ->select('id', 'kind', 'title', 'message', 'starts_at', 'ends_at', 'completed_at');
        $headings = ['ID', 'Type', 'Notice or to-do', 'Start', 'Planned stop', 'Completed', 'Planned minutes', 'Minutes to close'];
        $format = static function ($row) {
            $minutes = static function ($end) use ($row) {
                if (!$row->starts_at || !$end || $end < $row->starts_at) {
                    return null;
                }
                return (int) round((CarbonImmutable::parse($end, config('app.timezone'))->timestamp - CarbonImmutable::parse($row->starts_at, config('app.timezone'))->timestamp) / 60);
            };

            return [
                $row->id,
                $row->kind,
                $row->title ?: $row->message,
                $row->starts_at,
                $row->ends_at,
                $row->completed_at,
                $minutes($row->ends_at),
                $minutes($row->completed_at)
            ];
        };
        if ($request->boolean('csv')) {
            return response()->streamDownload(function () use ($rows, $format, $headings) {
                $out = fopen('php://output', 'w');
                fputcsv($out, $headings, ',', '"', '');
                foreach ($rows->cursor() as $row) {
                    $cells = $format($row);
                    if (preg_match('/^[\s\x00-\x1f]*[=+@-]/u', $cells[2])) {
                        $cells[2] = "'" . $cells[2];
                    }
                    fputcsv($out, $cells, ',', '"', '');
                }
                fclose($out);
            }, 'maintenance-history.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
        }
        $records = $rows->get()->map($format);
        $notices = $records->filter(fn($row) => $row[1] === 'notice');
        $late = $notices->filter(fn($row) => $row[4] && $row[5] > $row[4])->count();

        $average = $notices->avg(fn($row) => $row[7]);

        return view('maint::reports', compact('records', 'notices', 'late', 'average', 'filters', 'headings'));
    }
}
