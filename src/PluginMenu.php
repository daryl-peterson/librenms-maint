<?php

namespace DRP\Maint;

use Illuminate\Support\Facades\Gate;
use LibreNMS\Interfaces\Plugins\Hooks\MenuEntryHook;

/**
 * Class PluginMenu
 *
 * @package DRP\Maint
 */
final class PluginMenu implements MenuEntryHook {
    public function authorize(): bool {
        return Gate::allows('plugin.admin');
    }

    public function handle(string $pluginName): array {
        return ['maint::menu', ['pluginName' => $pluginName]];
    }
}
