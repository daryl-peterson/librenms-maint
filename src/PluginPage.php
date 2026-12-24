<?php

namespace DRP\Maint;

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

        return [
            'title' => __('Maintenance'),
            'content_view' => 'maint::plugin',
            'settings' => ['databaseStatus' => $status, 'items' => $items],
        ];
    }
}
