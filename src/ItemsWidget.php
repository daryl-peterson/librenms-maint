<?php

namespace DRP\Maint;

use App\Http\Controllers\Widgets\WidgetController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use LibreNMS\Interfaces\Plugins\PluginManagerInterface;

/**
 * Utility class for handling maintenance items widget.
 *
 * @package     librenms-maint
 * @author      Daryl Peterson <daryl.peterson@gmail.com>
 * @copyright   Copyright (c) 2026, Daryl Peterson
 * @license     https://opensource.org MIT License
 * @link        https://github.com/daryl-peterson/
 * @since       0.0.1
 */
abstract class ItemsWidget extends WidgetController {
    protected const string KIND = '';

    /**
     * Initialize the widget with the given plugin manager.
     *
     * @param PluginManagerInterface $plugins
     *
     * @since 0.0.1
     */
    public function __construct(private readonly PluginManagerInterface $plugins) {
    }

    /**
     * Get the view for the widget.
     *
     * @param Request $request
     * @return View|string
     *
     * @since 0.0.1
     */
    public function getView(Request $request): View|string {
        Gate::authorize('plugin.admin');
        if (! $this->plugins->pluginEnabled(PluginProvider::NAME)) {
            return e(__('Maintenance is disabled in Plugin Admin.'));
        }
        if (MaintenanceDatabase::status() !== MaintenanceDatabase::Ready) {
            return e(__('Open Maintenance database settings to check the connection and migrations.'));
        }

        if (static::KIND === 'todo') {
            $data = ['todos' => DB::connection('maint')->table('maint_items')
                ->where('kind', 'todo')->whereNull('completed_at')
                ->orderByDesc('priority')->orderByDesc('id')->get(['id', 'title', 'priority'])];
        } else {
            $data = ['notices' => DB::connection('maint')->table('maint_items')
                ->where('kind', 'notice')->whereNull('completed_at')
                ->orderByDesc('id')->get(['id', 'title'])];
        }

        return view('maint::widget', $data + ['kind' => static::KIND]);
    }
}
