<?php

namespace DRP\Maint;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use LibreNMS\Interfaces\Plugins\PluginManagerInterface;
use Throwable;

/**
 * Class SettingsController
 *
 * @package DRP\Maint
 */
final class SettingsController {
    public function __construct(private PluginManagerInterface $plugins) {
    }

    private function authorize(): void {
        Gate::authorize('plugin.admin');
        abort_unless($this->plugins->pluginEnabled(PluginProvider::NAME), 404);
    }

    public function credentials(Request $request): RedirectResponse {
        $this->authorize();
        $fields = $request->validate([
            'host' => ['required', 'string', 'max:253', 'regex:/^[a-zA-Z0-9.:-]+$/D'],
            'port' => 'required|integer|min:1|max:65535',
            'database' => ['required', 'string', 'max:64', 'regex:/^[a-zA-Z0-9_-]+$/D'],
            'username' => 'required|string|max:128',
            'password' => 'required|string|max:1024',
        ]);
        $back = redirect()->route('plugin.settings', ['plugin' => PluginProvider::NAME]);
        if (strcasecmp($fields['database'], DB::connection()->getDatabaseName()) === 0) {
            return $back->with('maint_error', __('Choose the shared plugin database. The LibreNMS database is reserved for core data.'));
        }
        try {
            $config = array_replace(config('maint.connection'), $fields);
            config(['database.connections.maint_probe' => $config]);
            DB::connection('maint_probe')->select('SELECT 1');
        } catch (Throwable) {
            return $back->with('maint_error', __('Connection failed. Check the host, port, database and credentials. Existing settings were kept.'));
        } finally {
            DB::purge('maint_probe');
            config(['database.connections.maint_probe' => null]);
        }

        DatabaseSettings::save(['database_auth' => Crypt::encryptString(json_encode($fields, JSON_THROW_ON_ERROR))]);

        return $back->with('maint_success', __('Connection tested and saved. Test migrations to check the selected database.'));
    }
}
