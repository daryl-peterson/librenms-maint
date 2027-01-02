<?php

namespace DRP\Maint;

use Illuminate\Console\Events\CommandFinished;
use Illuminate\Support\ServiceProvider;
use LibreNMS\Interfaces\Plugins\Hooks\MenuEntryHook;
use LibreNMS\Interfaces\Plugins\Hooks\SettingsHook;
use LibreNMS\Interfaces\Plugins\Hooks\SinglePageHook;
use LibreNMS\Interfaces\Plugins\PluginManagerInterface;

/**
 * Plugin provider for the maintenance plugin.
 *
 * @package     librenms-maint
 * @author      Daryl Peterson <daryl.peterson@gmail.com>
 * @copyright   Copyright (c) 2026, Daryl Peterson
 * @license     https://opensource.org MIT License
 * @link        https://github.com/daryl-peterson/
 * @since       0.0.1
 */
final class PluginProvider extends ServiceProvider {
    public const NAME = 'maintenance-todos';
    public const VERSION = '0.0.18';

    // Keep this list aligned with routes/web.php, including the dashboard widgets.
    private const ROUTES = [
        'device.maintenance',
        'maint.ports',
        'maint.automation',
        'maint.calendar',
        'maint.event',
        'maint.ics',
        'maint.appearance',
        'maint.branding',
        'maint.feed',
        'maint.public',
        'maint.public.calendar',
        'widget.maint-notices',
        'widget.maint-todos',
        'maint.database.test',
        'maint.database.upgrade',
        'maint.database.credentials',
        'maint.resources.export',
        'maint.circuits',
        'maint.circuit-providers',
        'maint.power',
        'maint.power-providers',
        'maint.plan',
        'maint.reports',
        'maint.subscribers',
        'maint.native',
        'maint.checklist',
        'maint.templates',
        'maint.audit',
        'maint.items.preview',
        'maint.items.contact',
        'maint.items.import',
        'maint.items.notice',
        'maint.items.todo',
        'maint.items.history',
        'maint.items.confirm-delete',
        'maint.items.destroy',
        'maint.items.edit',
        'maint.items.update',
        'maint.items.store',
        'maint.items.reopen',
        'maint.items.complete',
        'maint.progress.show',
        'maint.progress.store',
        'maint.progress.withdraw',
    ];

    /**
     * Retrieve project information from the composer.json file.
     *
     * @return array
     *
     * @since 0.0.1
     */
    public static function projectInfo(): array {
        $package = json_decode(file_get_contents(__DIR__ . '/../composer.json'), true, flags: JSON_THROW_ON_ERROR);
        $funding = array_column($package['funding'], 'url', 'type');

        return [
            'author' => $package['authors'][0],
            'sourceUrl' => $package['homepage'],
            'coffeeUrl' => $funding['other'],
            'sponsorUrl' => $funding['github'],
            'version' => self::VERSION,
        ];
    }

    /**
     * Register the plugin with the application.
     *
     * @return void
     *
     * @since 0.0.1
     */
    public function register(): void {
        $this->mergeConfigFrom(__DIR__ . '/../config/maint.php', 'maint');

        if ($this->app->runningInConsole()) {
            $this->callAfterResolving(\Illuminate\Console\Scheduling\Schedule::class, function ($schedule) {
                $schedule->call(fn() => MaintenanceJobs::run(app(PluginManagerInterface::class)))
                    ->name('maintenance-todos:tick')->everyMinute()->withoutOverlapping(10);
            });
            $this->app['events']->listen(CommandFinished::class, $this->clearStaleRouteCache(...));
        }
    }

    /**
     * Clear the stale route cache if necessary.
     *
     * @param CommandFinished $event
     * @return void
     *
     * @since 0.0.1
     */
    private function clearStaleRouteCache(CommandFinished $event): void {
        if (
            $event->command !== 'package:discover' || $event->exitCode !== 0
            || ! $this->app->routesAreCached() || $this->app['router']->has(self::ROUTES)
        ) {
            return;
        }

        $files = $this->app['files'];
        $path = $this->app->getCachedRoutesPath();
        // Another plugin may have cleared the shared cache during this same event.
        if ($files->exists($path) && ! $files->delete($path) && $files->exists($path)) {
            $event->output->writeln('<comment>Maintenance could not clear the stale route cache. Run ./lnms route:clear as the LibreNMS service user.</comment>');
        }
    }

    /**
     * Boot the plugin with the application.
     *
     * @param PluginManagerInterface $plugins
     * @return void
     *
     * @since 0.0.1
     */
    public function boot(PluginManagerInterface $plugins): void {
        // Native device pages build navigation from the host's tab registry.
        if (property_exists(\App\View\Components\Device\PageTabs::class, 'tabsClasses')
            && interface_exists(\LibreNMS\Interfaces\UI\DeviceTab::class)) {
            \App\View\Components\Device\PageTabs::$tabsClasses['maintenance'] ??= DeviceMaintenance::class;
        }

        $plugins->publishHook(self::NAME, MenuEntryHook::class, PluginMenu::class);
        $plugins->publishHook(self::NAME, SettingsHook::class, PluginSettings::class);
        $plugins->publishHook(self::NAME, SinglePageHook::class, PluginPage::class);

        DatabaseSettings::configure($plugins->getSettings(self::NAME));
        $translator = $this->app['translator'];
        $locale = $this->app->getLocale();
        $translator->load('*', 'widgets', $locale);
        $translator->addLines([
            'widgets.maint-notices.title' => __('Active Maintenance Notices'),
            'widgets.maint-todos.title' => __('Open To-Do List'),
        ], $locale);
        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'maint');
        $this->loadRoutesFrom(__DIR__ . '/../routes/web.php');
    }
}
