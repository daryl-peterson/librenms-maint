<?php

namespace DRP\Maint;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LibreNMS\Interfaces\Plugins\PluginManagerInterface;

final class NoticePublication
{
    public static function customerFields(Request $request, bool $draft = false, bool $closing = false): array
    {
        $fields = $request->validate([
            'body' => ($draft ? 'nullable' : 'required') . '|string|max:2000',
            'restoration_at' => 'nullable|date_format:Y-m-d\TH:i|after:starts_at',
            'impact' => 'nullable|string|in:' . implode(',', array_keys(ProgressController::IMPACTS)),
            'status' => 'required|in:' . implode(',', array_keys($closing ? ProgressController::LABELS : ProgressController::STATES)),
        ]);
        if (!$draft && !empty($fields['restoration_at'])) {
            $fields['restoration_at'] = str_replace('T', ' ', $fields['restoration_at']) . ':00';
        }

        return $fields;
    }

    public static function preview(PluginManagerInterface $plugins, ?int $id, array $fields): Response
    {
        $events = $id === null ? collect() : DB::connection('maint')->table('maint_updates')
            ->where('item_id', $id)->where('published', true)->latest('id')->get();
        $complete = $fields['status'] === 'completed';
        $events->prepend((object) ($fields + ['impact' => null, 'created_at' => now()->toDateTimeString(),
            'completed_at' => $complete ? now()->toDateTimeString() : null]));
        $section = $complete ? 'Completed' : ($fields['status'] === 'scheduled' ? 'Scheduled' : 'In progress');
        $branding = Branding::display($plugins->getSettings(PluginProvider::NAME));
        $html = view('maint::public', $branding + [
            'preview' => true, 'groups' => collect([$section => collect([$events])]), 'states' => ProgressController::LABELS,
        ])->render();

        return new Response($html, 200, ['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex']);
    }

    // Explicit allowlist: never pass the internal description, targets or recipients to the public view.
    public static function editorFields(Request $request, array $notice): array
    {
        return self::customerFields($request, false, $request->input('status') === 'completed') + array_intersect_key($notice,
            array_flip(['title', 'service', 'area', 'starts_at', 'ends_at']));
    }

    private static function fingerprint(Request $request, ?object $item): string
    {
        $form = $request->except(['_token', '_method', 'publish_token']);
        ksort($form);
        $latest = $item ? DB::connection('maint')->table('maint_updates')
            ->where('item_id', $item->id)->where('published', true)->max('id') : null;

        return hash('sha256', serialize([$request->user()?->getAuthIdentifier(), $form, $item, $latest]));
    }

    public static function issue(Request $request, ?object $item): string
    {
        $token = Str::random(40);
        session()->put('maint.preview.' . ($item->id ?? 'new'), [
            $token, self::fingerprint($request, $item), now()->addMinutes(30)->timestamp,
        ]);

        return $token;
    }

    public static function confirm(Request $request, ?object $item, array &$fields): ?array
    {
        if (!$request->has('publish_token')) {
            return null;
        }
        $preview = session()->pull('maint.preview.' . ($item->id ?? 'new'));
        if (!$preview || $preview[0] !== $request->input('publish_token') || $preview[2] <= now()->timestamp
            || $preview[1] !== self::fingerprint($request, $item)
            // Concurrent submissions may have read the same session before either request finishes.
            || !Cache::add('maint:published:' . $preview[0], true, 1800)) {
            throw ValidationException::withMessages([
                'publish_token' => __('The notice or preview changed, expired or was already used. Review a new preview before publishing.'),
            ]);
        }
        if ($request->boolean('close_private')) {
            return null;
        }
        $fields['draft'] = null;

        return self::editorFields($request, $fields);
    }

    // Called inside the notice transaction so the timeline and delivery queue commit together.
    public static function publish(int $id, array $fields): void
    {
        $complete = $fields['status'] === 'completed';
        Workflow::log($id, $complete ? 'Published and closed' : 'Published update',
            $fields['status'] . ' · ' . ($fields['impact'] ?? '') . ' · ' . $fields['ends_at']);
        DB::connection('maint')->table('maint_updates')->insert($fields + [
            'item_id' => $id, 'published' => true, 'created_at' => now(),
        ]);
        MaintenanceJobs::published($id, $complete);
    }
}
