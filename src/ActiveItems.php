<?php

namespace DRP\Maint;

use Illuminate\Support\Facades\DB;

/**
 * Utility class for handling active maintenance items.
 *
 * @package     librenms-maint
 * @author      Daryl Peterson <daryl.peterson@gmail.com>
 * @copyright   Copyright (c) 2026, Daryl Peterson
 * @license     https://opensource.org MIT License
 * @link        https://github.com/daryl-peterson/
 * @since       0.0.1
 */
final class ActiveItems {

    /**
     * Load active items.
     *
     * @param string|null $kind The kind of items to load.
     * @return array
     *
     * @since 0.0.1
     */
    public static function load(?string $kind = null): array {
        $rows = DB::connection('maint')->table('maint_items')->whereNull('completed_at')
            ->when($kind, fn($query) => $query->where('kind', $kind))
            ->orderByDesc('id')->get();
        $devices = ItemDevices::visibleNames($rows);
        $items = $rows->groupBy('kind');
        $noticeIds = $items->get('notice', collect())->pluck('id');
        $updates = DB::connection('maint')->table('maint_updates');
        $published = $noticeIds->isEmpty() ? collect() : (clone $updates)->whereIn(
            'id',
            $updates->whereIn('item_id', $noticeIds)->where('published', true)->groupBy('item_id')->selectRaw('MAX(id)')
        )->get()->keyBy('item_id');
        foreach ($items->get('notice', []) as $notice) {
            $notice->revision = Workflow::revision($notice, $published->get($notice->id));
        }
        Workflow::attach($items->get('notice', collect()));
        NoticeSchedules::attach($items->get('notice', collect()), $devices);
        foreach ($items->get('notice', []) as $notice) {
            $notice->latest = $published->get($notice->id);
            $notice->published = $notice->latest !== null;
        }

        $technicians = Planning::users();

        return compact('items', 'devices', 'technicians');
    }
}
