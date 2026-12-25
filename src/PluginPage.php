<?php

namespace DRP\Maint;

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
        $data = $status === MaintenanceDatabase::Ready ? ActiveItems::load() : [];

        return [
            'title' => __('Maintenance'),
            'content_view' => 'maint::plugin',
            'settings' => PluginProvider::projectInfo() + ['databaseStatus' => $status] + $data,
        ];
    }
}
