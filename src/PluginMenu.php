<?php

namespace DRP\Maint;

use Illuminate\Support\Facades\Gate;
use LibreNMS\Interfaces\Plugins\Hooks\MenuEntryHook;

/**
 * Plugin menu entry for the maintenance plugin.
 *
 * @package     librenms-maint
 * @author      Daryl Peterson <daryl.peterson@gmail.com>
 * @copyright   Copyright (c) 2026, Daryl Peterson
 * @license     https://opensource.org MIT License
 * @link        https://github.com/daryl-peterson/
 * @since       0.0.1
 */
final class PluginMenu implements MenuEntryHook {

    /**
     * Determine if the current user is authorized to view the plugin menu entry.
     *
     * @return bool
     *
     * @since 0.0.1
     */
    public function authorize(): bool {
        return Gate::allows('plugin.admin');
    }

    /**
     * Handle the plugin menu entry.
     *
     * @param string $pluginName
     * @return array
     *
     * @since 0.0.1
     */
    public function handle(string $pluginName): array {
        return ['maint::menu', ['pluginName' => $pluginName]];
    }
}
