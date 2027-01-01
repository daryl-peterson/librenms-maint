<?php

namespace DRP\Maint;

use App\Http\Controllers\Widgets\WidgetController;
use Illuminate\Http\Request;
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

        $data = ActiveItems::load(static::KIND);
        if (static::KIND === 'todo') {
            $linked = $data['items']->get('todo', collect())->pluck('parent_id')->filter()->unique()->all();
            $data['notices'] = $linked ? Workflow::noticeChoices($linked, false) : collect();
        }

        return view('maint::widget', $data + ['kind' => static::KIND]);
    }
}
