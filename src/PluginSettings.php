<?php

namespace DRP\Maint;

use Illuminate\Support\Facades\Gate;
use LibreNMS\Interfaces\Plugins\Hooks\SettingsHook;

final class PluginSettings implements SettingsHook
{
    public function authorize(): bool
    {
        return Gate::allows('plugin.admin');
    }

    public function handle(array $settings = []): array
    {

        return [
            'title' => __('Maintenance'),
            'content_view' => 'maint::settings',
            'settings' => PluginProvider::projectInfo() + [
                'databaseFields' => DatabaseSettings::display(),
                'hasDatabaseAuth' => isset($settings['database_auth']),
                'databaseStatus' => MaintenanceDatabase::status(),
            ],
        ];
    }
}
