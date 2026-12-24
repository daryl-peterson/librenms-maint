<?php

namespace DRP\Maint;

use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use LibreNMS\Interfaces\Plugins\PluginManagerInterface;
use Throwable;

final class DatabaseUpgradeController
{
    public function __construct(private PluginManagerInterface $plugins)
    {
    }

    public function check(): RedirectResponse
    {
        return $this->run(false);
    }

    public function upgrade(): RedirectResponse
    {
        return $this->run(true);
    }

    private function run(bool $apply): RedirectResponse
    {
        Gate::authorize('plugin.admin');
        abort_unless($this->plugins->pluginEnabled(PluginProvider::NAME), 404);
        $back = redirect()->route('plugin.settings', ['plugin' => PluginProvider::NAME]);
        try {
            $status = $apply ? MaintenanceDatabase::upgrade() : MaintenanceDatabase::status();
            $text = $apply ? __('Upgrade') : __('Migration test (read only)');

            return $back->with($status === MaintenanceDatabase::Ready ? 'maint_success' : 'maint_error',
                $text . ' — ' . __($status->value));
        } catch (Throwable $error) {
            report($error);

            return $back->with('maint_error', __('Database upgrade incomplete. Check the LibreNMS logs before retrying.'));
        }
    }
}
