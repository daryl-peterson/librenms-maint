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
 * Handle plugin settings for LibreNMS maintenance.
 *
 * @package     librenms-maint
 * @author      Daryl Peterson <daryl.peterson@gmail.com>
 * @copyright   Copyright (c) 2026, Daryl Peterson
 * @license     https://opensource.org MIT License
 * @link        https://github.com/daryl-peterson/
 * @since       0.0.1
 */
final class SettingsController {

    /**
     * SettingsController constructor.
     *
     * @param PluginManagerInterface $plugins
     *
     * @since 0.0.1
     */
    public function __construct(private PluginManagerInterface $plugins) {
    }

    /**
     * Authorize the current user for plugin administration.
     *
     * @return void
     *
     * @since 0.0.1
     */
    private function authorize(): void {
        Gate::authorize('plugin.admin');
        abort_unless($this->plugins->pluginEnabled(PluginProvider::NAME), 404);
    }

    /**
     * Display the appearance settings page.
     *
     * @return \Illuminate\View\View
     *
     * @since 0.0.1
     */
    public function appearance(): \Illuminate\View\View {
        $this->authorize();
        $settings = Branding::display($this->plugins->getSettings(PluginProvider::NAME));
        $settings['colors'] = Branding::palette(old('colors', $settings['colors']));

        return view('maint::branding', $settings);
    }

    /**
     * Handle the branding settings form submission.
     *
     * @param Request $request
     * @return RedirectResponse
     *
     * @since 0.0.1
     */
    public function branding(Request $request): RedirectResponse {
        $this->authorize();
        $fields = $request->validate([
            'colors' => 'sometimes|array:' . implode(',', array_keys(Branding::COLORS)),
            'colors.*' => ['required', 'string', 'regex:' . Branding::COLOR_PATTERN],
            'company_name' => 'present|nullable|string|max:120',
            'remove_logo' => 'sometimes|boolean',
            'logo' => 'bail|nullable|file|max:2048|mimetypes:image/png,image/jpeg,image/webp|dimensions:max_width=3000,max_height=3000|prohibited_if:remove_logo,1',
        ]);
        $changes = ['company_name' => trim($fields['company_name'] ?? '')];
        if (isset($fields['colors'])) {
            $changes['public_colors'] = Branding::palette($fields['colors']);
        }
        if ($request->boolean('remove_logo')) {
            $changes['company_logo'] = null;
        } elseif ($request->hasFile('logo')) {
            $changes['company_logo'] = Branding::logo($request->file('logo'));
        }
        DatabaseSettings::save($changes);

        return redirect()->route('maint.appearance')
            ->with('branding_saved', __('Public page branding saved.'));
    }

    /**
     * Handle the credentials settings form submission.
     *
     * @param Request $request
     * @return RedirectResponse
     *
     * @since 0.0.1
     */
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
