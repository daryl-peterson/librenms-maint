<?php

namespace DRP\Maint;

use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use LibreNMS\Interfaces\Plugins\PluginManagerInterface;

final class PublicStatusController
{
    public function __invoke(PluginManagerInterface $plugins): Response
    {
        $headers = [
            'Cache-Control' => 'no-store, private',
            'X-Robots-Tag' => 'noindex, nofollow',
            'Content-Security-Policy' => "default-src 'none'; img-src data:; style-src 'unsafe-inline'; base-uri 'none'; frame-ancestors 'none'; form-action 'none'",
        ];
        if (! $plugins->pluginEnabled(PluginProvider::NAME)) {
            return new Response('Not found', 404, $headers);
        }

        try {
            if (MaintenanceDatabase::status() === MaintenanceDatabase::Ready) {
                $rows = DB::connection('maint')->table('maint_updates as u')
                    ->join('maint_items as i', 'i.id', '=', 'u.item_id')
                    ->where('i.kind', 'notice')->where('u.published', true)
                    ->where(fn ($query) => $query->whereNull('i.completed_at')
                        ->orWhere('i.completed_at', '>=', now()->subDays(7)))
                    ->orderByDesc('u.id')
                    ->get(['u.item_id', 'u.title', 'u.status', 'u.starts_at', 'u.ends_at', 'u.body', 'u.created_at', 'i.completed_at'])
                    ->groupBy('item_id');
                $groups = $rows->groupBy(function ($timeline) {
                    $current = $timeline->first();

                    return $current->completed_at ? 'Completed' : ($current->status === 'scheduled' ? 'Scheduled' : 'In progress');
                });

                $branding = Branding::display($plugins->getSettings(PluginProvider::NAME));

                return new Response(view('maint::public', $branding + ['groups' => $groups, 'states' => ProgressController::STATES])->render(), 200, $headers);
            }
        } catch (\Throwable $error) {
            report($error);
        }

        return new Response('Maintenance status is temporarily unavailable. Please try again later.', 503, $headers);
    }
}
