<?php

namespace DRP\Maint;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use LibreNMS\Interfaces\Plugins\PluginManagerInterface;

/**
 * Controller for handling public status of maintenance notices.
 *
 * @package     librenms-maint
 * @author      Daryl Peterson <daryl.peterson@gmail.com>
 * @copyright   Copyright (c) 2026, Daryl Peterson
 * @license     https://opensource.org MIT License
 * @link        https://github.com/daryl-peterson/
 * @since       0.0.1
 */
final class PublicStatusController {
    /**
     * Handle the default public status request.
     *
     * @param PluginManagerInterface $plugins
     * @return Response
     *
     * @since 0.0.1
     */
    public function __invoke(PluginManagerInterface $plugins): Response {
        return $this->respond($plugins, false);
    }

    /**
     * Handle the public status feed request.
     *
     * @param PluginManagerInterface $plugins
     * @return JsonResponse
     *
     * @since 0.0.1
     */
    public function feed(PluginManagerInterface $plugins): JsonResponse {
        return $this->respond($plugins, true);
    }

    /**
     * Handle the public status event request.
     *
     * @param int $id
     * @param PluginManagerInterface $plugins
     * @return Response
     *
     * @since 0.0.1
     */
    public function event(int $id, PluginManagerInterface $plugins): Response {
        return $this->respond($plugins, false, $id);
    }

    /**
     * Handle the public status calendar request.
     *
     * @param int $id
     * @param PluginManagerInterface $plugins
     * @return Response
     *
     * @since 0.0.1
     */
    public function calendar(int $id, PluginManagerInterface $plugins): Response {
        return $this->respond($plugins, false, $id, true);
    }

    public function browse(Request $request, PluginManagerInterface $plugins): Response {
        return $this->respond($plugins, false, browse: $request);
    }

    private function calendarDate(Request $request): ?CarbonImmutable {
        $today = CarbonImmutable::today(config('app.timezone'));
        $params = $request->query();
        $day = array_key_exists('day', $params);
        $value = $day ? $params['day'] : ($params['month'] ?? $today->format('Y-m'));
        if (!is_string($value) || ($day && isset($params['month']))) {
            return null;
        }
        $date = $day ? $value : $value . '-01';
        if (!preg_match('/^[1-9]\d{3}-\d{2}-\d{2}$/D', $date) ||
            !checkdate((int) substr($date, 5, 2), (int) substr($date, 8), (int) substr($date, 0, 4))) {
            return null;
        }

        return CarbonImmutable::parse($date, config('app.timezone'))->startOfDay();
    }

    /**
     * Respond to the public status request.
     *
     * @param PluginManagerInterface $plugins
     * @param bool $json
     * @param int|null $id
     * @param bool $calendar
     * @param Request|null $browse
     * @return Response|JsonResponse
     *
     * @since 0.0.1
     */
    private function respond(PluginManagerInterface $plugins, bool $json, ?int $id = null, bool $calendar = false, ?Request $browse = null): Response|JsonResponse {
        $nonce = base64_encode(random_bytes(18));
        $headers = [
            'Cache-Control' => 'no-store, private',
            'X-Robots-Tag' => 'noindex, nofollow',
            'Content-Security-Policy' => "default-src 'none'; script-src 'nonce-{$nonce}'; img-src data:; style-src 'unsafe-inline'; base-uri 'none'; frame-ancestors 'none'; form-action 'none'",
        ];
        if (! $plugins->pluginEnabled(PluginProvider::NAME)) {
            return $json ? new JsonResponse(['error' => 'Not found'], 404, $headers) : new Response('Not found', 404, $headers);
        }

        $date = $browse ? $this->calendarDate($browse) : null;
        if ($browse && !$date) {
            return new Response('Invalid calendar date', 404, $headers);
        }
        $monthView = $browse && !$browse->has('day');

        try {
            if (MaintenanceDatabase::status() === MaintenanceDatabase::Ready) {
                $query = DB::connection('maint')->table('maint_updates as u')
                    ->join('maint_items as i', 'i.id', '=', 'u.item_id')
                    ->where('i.kind', 'notice')->where('u.published', true)
                    ->where(fn($query) => $query->whereNull('i.completed_at')
                        ->orWhere('i.completed_at', '>=', now()->subDays(7)))
                    ->when($id !== null, fn($query) => $query->where('i.id', $id))
                    ->orderByDesc('u.id');

                if ($date) {
                    // Filter the latest published window, never a private edit or an older update.
                    $end = $monthView ? $date->addMonth() : $date->addDay();
                    $windows = (clone $query)->reorder()->whereIn('u.id', function ($latest) {
                        $latest->from('maint_updates')->selectRaw('MAX(id)')->where('published', true)->groupBy('item_id');
                    })->where('u.starts_at', '<', $end)->where('u.ends_at', '>', $date);
                    if ($monthView) {
                        $counts = array_fill(1, $date->daysInMonth, 0);
                        foreach ($windows->get(['u.starts_at', 'u.ends_at']) as $window) {
                            $first = max($date, CarbonImmutable::parse($window->starts_at, $date->timezone)->startOfDay());
                            $stop = min($end, CarbonImmutable::parse($window->ends_at, $date->timezone));
                            for ($day = $first; $day < $stop; $day = $day->addDay()) {
                                $counts[$day->day]++;
                            }
                        }

                        $branding = Branding::display($plugins->getSettings(PluginProvider::NAME));

                        return new Response(view('maint::public', $branding + ['month' => $date, 'counts' => $counts])->render(), 200, $headers);
                    }
                    $query->whereIn('u.item_id', $windows->select('u.item_id'));
                }
                $rows = $query->get(['u.item_id', 'u.title', 'u.service', 'u.area', 'u.restoration_at', 'u.status', 'u.impact', 'u.starts_at', 'u.ends_at', 'u.body', 'u.created_at', 'i.completed_at'])
                    ->groupBy('item_id');
                if ($id !== null && $rows->isEmpty()) {
                    return new Response('Not found', 404, $headers);
                }
                if ($calendar) {
                    $event = $rows->first()->first();
                    $event->url = route('maint.event', $id);
                    $event->key = 'public-' . $id;

                    return CalendarFile::download([$event]);
                }
                $groups = $rows->groupBy(function ($timeline) {
                    $current = $timeline->first();

                    return $current->completed_at ? 'Completed' : ($current->status === 'scheduled' ? 'Scheduled' : 'In progress');
                })->map(fn($timelines, $section) => $timelines->sortBy(
                    fn($events) => $section === 'Completed' ? $events->first()->completed_at : $events->first()->starts_at,
                    SORT_REGULAR,
                    $section === 'Completed'
                ));

                $branding = Branding::display($plugins->getSettings(PluginProvider::NAME));
                if ($json) {
                    return new JsonResponse(PublicStatusFeed::build($groups, $branding), 200, $headers);
                }

                return new Response(view('maint::public', $branding + ['selectedDay' => $date, 'nonce' => $nonce, 'single' => $id !== null, 'groups' => $groups, 'states' => ProgressController::LABELS])->render(), 200, $headers);
            }
        } catch (\Throwable $error) {
            report($error);
        }

        $message = 'Maintenance status is temporarily unavailable. Please try again later.';

        return $json ? new JsonResponse(['error' => $message], 503, $headers) : new Response($message, 503, $headers);
    }
}
