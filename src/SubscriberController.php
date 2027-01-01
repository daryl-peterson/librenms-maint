<?php

namespace DRP\Maint;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use LibreNMS\Interfaces\Plugins\PluginManagerInterface;

/**
 * Handle subscriber management for LibreNMS maintenance.
 *
 * @package     librenms-maint
 * @author      Daryl Peterson <daryl.peterson@gmail.com>
 * @copyright   Copyright (c) 2026, Daryl Peterson
 * @license     https://opensource.org MIT License
 * @link        https://github.com/daryl-peterson/
 * @since       0.0.1
 */
final class SubscriberController {

    /**
     * Handle the subscriber management request.
     *
     * @param Request $request
     * @param PluginManagerInterface $plugins
     * @return \Illuminate\Http\RedirectResponse|\Illuminate\View\View
     *
     * @since 0.0.1
     */
    public function __invoke(Request $request, PluginManagerInterface $plugins) {
        Workflow::authorize($plugins);
        $db = DB::connection('maint');
        $list = $db->table('maint_subscribers');
        if ($request->isMethod('get')) {
            return view('maint::subscribers', ['subscribers' => $list->orderBy('email')->get()]);
        }
        $data = $request->validate([
            'action' => 'required|in:add,remove',
            'email' => 'required_if:action,add|email:filter|max:254',
            'consent' => 'accepted_if:action,add',
            'id' => 'required_if:action,remove|integer|min:1',
        ]);
        $db->transaction(function () use ($data, $list, $db) {
            if ($data['action'] === 'add') {
                $added = $list->insertOrIgnore(['email' => strtolower($data['email']), 'created_at' => now()]);
                if ($added) {
                    Workflow::log(null, 'Added customer subscription');
                }
            } else {
                $row = (clone $list)->lockForUpdate()->find($data['id']);
                abort_unless($row, 404);
                $list->delete($row->id);
                // Keep deliveries addressed explicitly to this recipient on a notice.
                $pending = $db->table('maint_deliveries')->where('audience', 'customer')
                    ->whereNull('sent_at')->where('recipient', $row->email);
                $notices = (clone $pending)->distinct()->pluck('item_id');
                $keep = $db->table('maint_items')->whereIn('id', $notices)->pluck('recipients', 'id')
                    ->filter(fn($addresses) => in_array($row->email, array_map('strtolower', Planning::addresses($addresses)), true))
                    ->keys();
                $pending->whereNotIn('item_id', $keep)->delete();
                Workflow::log(null, 'Removed customer subscription');
            }
        });

        return redirect()->route('maint.subscribers');
    }
}
