<?php

namespace DRP\Maint;

use App\Models\Device;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use LibreNMS\Interfaces\Plugins\Hooks\SinglePageHook;

final class PluginPage implements SinglePageHook
{
    public function authorize(): bool
    {
        return Gate::allows('plugin.admin');
    }

    public function handle(): array
    {
        $status = MaintenanceDatabase::status();
        $items = $status === MaintenanceDatabase::Ready
            ? DB::connection('maint')->table('maint_items')->whereNull('completed_at')->orderByDesc('id')->get()->groupBy('kind')
            : collect();

        $ids = $items->get('todo', collect())->pluck('device_id')->filter()->unique();
        $devices = $ids->isEmpty() ? collect() : Device::whereKey($ids->all())->get()
            ->filter(fn (Device $device) => Gate::allows('view', $device))
            ->pluck('hostname', 'device_id');

        return [
            'title' => __('Maintenance'),
            'content_view' => 'maint::plugin',
            'settings' => PluginProvider::projectInfo() + ['databaseStatus' => $status, 'items' => $items, 'devices' => $devices],
        ];
    }
}
