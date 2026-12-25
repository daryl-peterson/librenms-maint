<?php

namespace DRP\Maint;

use App\Models\Device;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use LibreNMS\Cache\DeviceMaintenanceCache;
use LibreNMS\Enum\MaintenanceStatus;

final class ActiveItems
{
    public static function load(?string $kind = null): array
    {
        $rows = DB::connection('maint')->table('maint_items')->whereNull('completed_at')
            ->when($kind, fn ($query) => $query->where('kind', $kind))
            ->orderByDesc('id')->get();
        $ids = $rows->pluck('device_id')->filter()->unique();
        $devices = $ids->isEmpty() ? collect() : Device::whereKey($ids->all())->get()
            ->filter(fn (Device $device) => Gate::allows('view', $device))
            ->pluck('hostname', 'device_id');

        $items = $rows->groupBy('kind');
        $maintenance = null;
        foreach ($items->get('notice', []) as $notice) {
            $notice->reminder = self::reminder($devices->has($notice->device_id) ? $notice->device_id : null, $maintenance);
        }

        return compact('items', 'devices');
    }

    private static function reminder(?int $id, ?DeviceMaintenanceCache &$maintenance): ?string
    {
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
