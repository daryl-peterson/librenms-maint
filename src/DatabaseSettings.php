<?php

namespace DRP\Maint;

use App\Models\Plugin;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * DatabaseSettings handles the configuration and management of the maintenance database connection.
 *
 * @package     librenms-maint
 * @author      Daryl Peterson <daryl.peterson@gmail.com>
 * @copyright   Copyright (c) 2026, Daryl Peterson
 * @license     https://opensource.org MIT License
 * @link        https://github.com/daryl-peterson/
 * @since       0.0.1
 */
final class DatabaseSettings {
    /**
     * Configure the database connection for maintenance.
     *
     * @param array $settings The database settings.
     * @return void
     *
     * @since 0.0.1
     */
    public static function configure(array $settings): void {
        $config = config('maint.connection');
        if (isset($settings['database_auth'])) {
            try {
                $saved = json_decode(Crypt::decryptString($settings['database_auth']), true, flags: JSON_THROW_ON_ERROR);
                $config = array_replace($config, Arr::only($saved, ['host', 'port', 'database', 'username', 'password']));
            } catch (\Throwable) {
                // Do not silently switch databases if the application key changed.
                $config['username'] = null;
                $config['password'] = null;
            }
        }
        config(['database.connections.maint' => $config]);
    }

    /**
     * Get the current database connection settings for maintenance.
     *
     * @return array
     *
     * @since 0.0.1
     */
    public static function display(): array {
        return Arr::only(config('database.connections.maint'), ['host', 'port', 'database', 'username']);
    }

    /**
     * Save changes to the plugin settings for the maintenance database connection.
     *
     * @param array $changes The changes to save.
     * @return void
     *
     * @since 0.0.1
     */
    public static function save(array $changes): void {
        DB::transaction(function () use ($changes) {
            $plugin = Plugin::versionTwo()->where('plugin_name', PluginProvider::NAME)->lockForUpdate()->firstOrFail();
            $plugin->settings = array_replace((array) $plugin->settings, $changes);
            $plugin->saveOrFail();
        });
    }
}
