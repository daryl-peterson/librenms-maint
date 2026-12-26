<?php

namespace DRP\Maint;

use Illuminate\Support\Facades\DB;
use LibreNMS\Cache\DeviceMaintenanceCache;
use LibreNMS\Enum\MaintenanceStatus;

/**
 * Class ActiveItems
 *
 * @package DRP\Maint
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
        $published = $noticeIds->isEmpty() ? collect() : DB::connection('maint')->table('maint_updates')
            ->whereIn('item_id', $noticeIds)->where('published', true)->distinct()->pluck('item_id')->flip();
        $maintenance = null;
        foreach ($items->get('notice', []) as $notice) {
            $notice->published = $published->has($notice->id);
            $notice->reminder = self::reminder($devices->has($notice->device_id) ? $notice->device_id : null, $maintenance);
        }

        return compact('items', 'devices');
    }

    /**
     * Get the reminder message for a device.
     *
     * @param int|null $id The device ID.
     * @param DeviceMaintenanceCache|null $maintenance The maintenance cache instance.
     * @return string|null
     *
     * @since 0.0.1
     */
    private static function reminder(?int $id, ?DeviceMaintenanceCache &$maintenance): ?string {
        if (! $id) {
            return __('No device could be verified. Check that all affected devices are assigned to a maintenance window.');
        }

        try {
            $maintenance ??= app(DeviceMaintenanceCache::class);

            return match ($maintenance->statusFor($id)) {
                MaintenanceStatus::SkipAlerts, MaintenanceStatus::MuteAlerts => null,
                MaintenanceStatus::RunAlerts => __('This maintenance window still runs alerts. Select Skip Alerts or Mute Alerts.'),
                default => __('No active maintenance window covers this device. Schedule maintenance with Skip Alerts or Mute Alerts before work starts.'),
            };
        } catch (\Throwable) {
            return __('Unable to verify maintenance. Check alert suppression before starting work.');
        }
    }
}
