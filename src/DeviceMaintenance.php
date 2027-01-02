<?php

namespace DRP\Maint;

use App\Models\Device;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use LibreNMS\Interfaces\Plugins\PluginManagerInterface;
use LibreNMS\Interfaces\UI\DeviceTab;

final class DeviceMaintenance implements DeviceTab
{
    public function visible(Device $device): bool
    {
        return Gate::allows('plugin.admin') && Gate::allows('view', $device)
            && app(PluginManagerInterface::class)->pluginEnabled(PluginProvider::NAME);
    }

    public function slug(): string
    {
        return 'maintenance';
    }

    public function icon(): string
    {
        return 'fa-wrench';
    }

    public function name(): string
    {
        return __('Maintenance');
    }

    public function __invoke(Request $request, string $device): View
    {
        $device = Device::findOrFail($device);
        $data = $this->data($device, $request);

        return view('maint::device-page', compact('device', 'data'));
    }

    public function data(Device $device, Request $request): array
    {
        Gate::authorize('view', $device);
        Workflow::authorize(app(PluginManagerInterface::class));
        $db = DB::connection('maint');
        $id = $device->device_id;
        $items = $db->table('maint_items')->whereNull('completed_at')
            ->where(fn ($q) => $q->where('device_id', $id)->orWhereNotNull('targets'))
            ->orderBy('starts_at')->orderByDesc('priority')->get()
            ->filter(fn ($row) => (int) $row->device_id === (int) $id
                || isset(Targets::resolve(Targets::keys($row), false)['devices'][$id]))
            ->groupBy('kind');
        $resources = [];
        foreach (['circuits' => 'circuit', 'power_meters' => 'power'] as $table => $type) {
            $query = $db->table("maint_$table");
            if ($type === 'power' && $device->location_id && PowerLocations::visible([(int) $device->location_id])->isNotEmpty()) {
                $query->where(fn ($q) => $q->where('device_id', $id)->orWhere(
                    fn ($site) => $site->whereNull('device_id')->where('location_id', $device->location_id)
                ));
            } else {
                $query->where('device_id', $id);
            }
            $records = $query->orderBy('reference')->get();
            if ($type === 'power') {
                PowerLocations::attach($records);
            }
            if ($type === 'circuit') {
                CircuitPorts::attach($records, collect([$id => $device->hostname]));
            }
            $providers = $db->table("maint_{$type}_providers")->whereIn('id', $records->pluck('provider_id'))->get()->keyBy('id');
            $resources[$type] = compact('records', 'providers');
        }

        return compact('items', 'resources');
    }
}
