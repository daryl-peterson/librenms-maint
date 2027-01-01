<?php

namespace DRP\Maint;

use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use LibreNMS\Interfaces\Plugins\PluginManagerInterface;
use Throwable;

/**
 * DatabaseUpgradeController handles the checking and upgrading of the maintenance database.
 *
 * @package     librenms-maint
 * @author      Daryl Peterson <daryl.peterson@gmail.com>
 * @copyright   Copyright (c) 2026, Daryl Peterson
 * @license     https://opensource.org MIT License
 * @link        https://github.com/daryl-peterson/
 * @since       0.0.1
 */
final class DatabaseUpgradeController {

    /**
     * DatabaseUpgradeController constructor.
     *
     * @param PluginManagerInterface $plugins The plugin manager instance.
     *
     * @since 0.0.1
     */
    public function __construct(private PluginManagerInterface $plugins) {
    }

    /**
     * Check the status of the database upgrade.
     *
     * @return RedirectResponse
     *
     * @since 0.0.1
     */
    public function check(): RedirectResponse {
        return $this->run(false);
    }

    /**
     * Perform the database upgrade.
     *
     * @return RedirectResponse
     *
     * @since 0.0.1
     */
    public function upgrade(): RedirectResponse {
        return $this->run(true);
    }

    /**
     * Run the database upgrade or check its status.
     *
     * @param bool $apply Whether to apply the upgrade.
     * @return RedirectResponse
     *
     * @since 0.0.1
     */
    private function run(bool $apply): RedirectResponse {
        Gate::authorize('plugin.admin');
        abort_unless($this->plugins->pluginEnabled(PluginProvider::NAME), 404);
        $back = redirect()->route('plugin.settings', ['plugin' => PluginProvider::NAME]);
        try {
            $status = $apply ? MaintenanceDatabase::upgrade() : MaintenanceDatabase::status();
            $text = $apply ? __('Upgrade') : __('Migration test (read only)');

            return $back->with(
                $status === MaintenanceDatabase::Ready ? 'maint_success' : 'maint_error',
                $text . ' — ' . __($status->value)
            );
        } catch (Throwable $error) {
            report($error);

            return $back->with('maint_error', __('Database upgrade incomplete. Check the LibreNMS logs before retrying.'));
        }
    }
}
