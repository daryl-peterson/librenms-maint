<?php

namespace DRP\Maint;

use Illuminate\Http\{Request, RedirectResponse};
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use LibreNMS\Interfaces\Plugins\PluginManagerInterface;

/**
 * AutomationController handles the automation rules for maintenance tasks.
 *
 * @package     librenms-maint
 * @author      Daryl Peterson <daryl.peterson@gmail.com>
 * @copyright   Copyright (c) 2026, Daryl Peterson
 * @license     https://opensource.org MIT License
 * @link        https://github.com/daryl-peterson/
 * @since       0.0.1
 */
final class AutomationController {
    public const EVENTS = [
        'assigned' => 'Assignment',
        'scheduled' => 'Scheduled',
        'day' => '24 hours before',
        'hour' => '1 hour before',
        'working' => 'Started',
        'update' => 'Progress',
        'delayed' => 'Delayed',
        'overdue' => 'Overdue',
        'expiry' => 'Suppression ending in 15 minutes',
        'completed' => 'Completed',
    ];

    /**
     * Get the automation settings.
     *
     * @return array
     *
     * @since 0.0.1
     */
    public static function settings(): array {
        $json = DB::connection('maint')->table('maint_rules')->where('id', 1)->value('settings');

        return json_decode($json ?? '{}', true) + [
            'repeat_hours' => 0,
            'customer' => [],
            'team' => [],
            'start' => false,
            'end' => false,
            'start_message' => 'Scheduled maintenance has started.',
            'subject' => '{company} · {event} · {title}',
            'body' => "{event}\n{title}\n{start} – {end}\n{message}\n{url}",
        ];
    }

    /**
     * Handle the automation settings request.
     *
     * @param Request $request
     * @param PluginManagerInterface $plugins
     * @return View|RedirectResponse
     *
     * @since 0.0.1
     */
    public function __invoke(Request $request, PluginManagerInterface $plugins): View|RedirectResponse {
        Workflow::authorize($plugins);
        $db = DB::connection('maint');
        if ($request->isMethod('get')) {
            return view('maint::automation', [
                'rules' => self::settings(),
                'events' => self::EVENTS,
                'failed' => $db->table('maint_deliveries')->whereNull('sent_at')->where('attempts', '>=', 3)->count(),
            ]);
        }
        $fields = $request->validate([
            'repeat_hours' => 'integer|in:0,1,4,12,24',
            'customer' => 'array',
            'team' => 'array',
            'customer.*' => 'string|in:' . implode(',', array_diff(array_keys(self::EVENTS), ['assigned', 'expiry'])),
            'team.*' => 'string|in:' . implode(',', array_keys(self::EVENTS)),
            'start_message' => 'required|string|max:2000',
            'subject' => 'required|string|max:180',
            'body' => 'required|string|max:4000',
        ]);
        $fields['start'] = $request->boolean('start');
        $fields['end'] = $request->boolean('end');
        $db->table('maint_rules')->updateOrInsert(['id' => 1], ['settings' => json_encode($fields, JSON_THROW_ON_ERROR)]);
        Workflow::log(null, 'Updated automation rules');

        return redirect()->route('maint.automation')->with('maint_saved', true);
    }
}
