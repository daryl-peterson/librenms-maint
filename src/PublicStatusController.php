<?php

namespace DRP\Maint;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use LibreNMS\Interfaces\Plugins\PluginManagerInterface;

final class PublicStatusController
{
    public function __invoke(PluginManagerInterface $plugins): Response
    {
        return $this->respond($plugins, false);
    }

    public function feed(PluginManagerInterface $plugins): JsonResponse
    {
        return $this->respond($plugins, true);
    }

    public function event(int $id, PluginManagerInterface $plugins): Response
    {
        return $this->respond($plugins, false, $id);
    }

    public function calendar(int $id, PluginManagerInterface $plugins): Response
    {
        return $this->respond($plugins, false, $id, true);
    }

    private function respond(PluginManagerInterface $plugins, bool $json, ?int $id = null, bool $calendar = false): Response|JsonResponse
    {
        $nonce = base64_encode(random_bytes(18));
        $headers = [
            'Cache-Control' => 'no-store, private',
            'X-Robots-Tag' => 'noindex, nofollow',
            'Content-Security-Policy' => "default-src 'none'; script-src 'nonce-{$nonce}'; img-src data:; style-src 'unsafe-inline'; base-uri 'none'; frame-ancestors 'none'; form-action 'none'",
        ];
        if (! $plugins->pluginEnabled(PluginProvider::NAME)) {
            return $json ? new JsonResponse(['error' => 'Not found'], 404, $headers) : new Response('Not found', 404, $headers);
        }

        try {
            if (MaintenanceDatabase::status() === MaintenanceDatabase::Ready) {
                $rows = DB::connection('maint')->table('maint_updates as u')
                    ->join('maint_items as i', 'i.id', '=', 'u.item_id')
                    ->where('i.kind', 'notice')->where('u.published', true)
                    ->where(fn ($query) => $query->whereNull('i.completed_at')
                        ->orWhere('i.completed_at', '>=', now()->subDays(7)))
                    ->when($id !== null, fn ($query) => $query->where('i.id', $id))
                    ->orderByDesc('u.id')
                    ->get(['u.item_id', 'u.title', 'u.service', 'u.area', 'u.restoration_at', 'u.status', 'u.impact', 'u.starts_at', 'u.ends_at', 'u.body', 'u.created_at', 'i.completed_at'])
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
                })->map(fn ($timelines, $section) => $timelines->sortBy(
                    fn ($events) => $section === 'Completed' ? $events->first()->completed_at : $events->first()->starts_at,
                    SORT_REGULAR,
                    $section === 'Completed'
                ));

                $branding = Branding::display($plugins->getSettings(PluginProvider::NAME));

                if ($json) {
                    return new JsonResponse(PublicStatusFeed::build($groups, $branding), 200, $headers);
                }

                return new Response(view('maint::public', $branding + ['nonce' => $nonce, 'single' => $id !== null, 'groups' => $groups, 'states' => ProgressController::LABELS])->render(), 200, $headers);
            }
        } catch (\Throwable $error) {
            report($error);
        }

        $message = 'Maintenance status is temporarily unavailable. Please try again later.';

        return $json ? new JsonResponse(['error' => $message], 503, $headers) : new Response($message, 503, $headers);
    }
}
