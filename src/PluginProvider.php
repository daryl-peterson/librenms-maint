<?php

namespace DRP\Maint;

use Illuminate\Support\ServiceProvider;
use LibreNMS\Interfaces\Plugins\Hooks\MenuEntryHook;
use LibreNMS\Interfaces\Plugins\Hooks\SettingsHook;
use LibreNMS\Interfaces\Plugins\Hooks\SinglePageHook;
use LibreNMS\Interfaces\Plugins\PluginManagerInterface;

final class PluginProvider extends ServiceProvider {
    public const NAME = 'maintenance-todos';
    public const VERSION = '0.0.3';

    public static function projectInfo(): array
    {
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

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/maint.php', 'maint');
    }

    public function boot(PluginManagerInterface $plugins): void {
        $plugins->publishHook(self::NAME, MenuEntryHook::class, PluginMenu::class);
        $plugins->publishHook(self::NAME, SettingsHook::class, PluginSettings::class);
        $plugins->publishHook(self::NAME, SinglePageHook::class, PluginPage::class);

        DatabaseSettings::configure($plugins->getSettings(self::NAME));
        $translator = $this->app['translator'];
        $locale = $this->app->getLocale();
        $translator->load('*', 'widgets', $locale);
        $translator->addLines([
            'widgets.maint-notices.title' => __('Active Maintenance Notices'),
            'widgets.maint-todos.title' => __('Open To-Dos'),
        ], $locale);
        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'maint');
        $this->loadRoutesFrom(__DIR__ . '/../routes/web.php');
    }
}
