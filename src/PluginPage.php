<?php

namespace DRP\Maint;

use Illuminate\Support\Facades\Gate;
use LibreNMS\Interfaces\Plugins\Hooks\SinglePageHook;

/**
 * Plugin page for the maintenance plugin.
 *
 * @package     librenms-maint
 * @author      Daryl Peterson <daryl.peterson@gmail.com>
 * @copyright   Copyright (c) 2026, Daryl Peterson
 * @license     https://opensource.org MIT License
 * @link        https://github.com/daryl-peterson/
 * @since       0.0.1
 */
final class PluginPage implements SinglePageHook {
    /**
     * Determine if the current user is authorized to view the plugin page.
     *
     * @return bool
     *
     * @since 0.0.1
     */
    public function authorize(): bool {
        return Gate::allows('plugin.admin');
    }

    /**
     * Handle the plugin page.
     *
     * @return array
     *
     * @since 0.0.1
     */
    public function handle(): array {
        return [
            'title' => __('Maintenance'),
            'content_view' => 'maint::plugin',
            'settings' => PluginProvider::projectInfo(),
        ];
    }
}
