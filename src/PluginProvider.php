<?php

namespace DRP\Maint;

use Illuminate\Support\ServiceProvider;
use LibreNMS\Interfaces\Plugins\Hooks\MenuEntryHook;
use LibreNMS\Interfaces\Plugins\Hooks\SettingsHook;
use LibreNMS\Interfaces\Plugins\Hooks\SinglePageHook;
use LibreNMS\Interfaces\Plugins\PluginManagerInterface;

final class PluginProvider extends ServiceProvider {
    public const NAME = 'maintenance-todos';
    public const VERSION = '0.2.0';

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/maint.php', 'maint');
    }

    public function boot(PluginManagerInterface $plugins): void {
        $plugins->publishHook(self::NAME, MenuEntryHook::class, PluginMenu::class);
        $plugins->publishHook(self::NAME, SettingsHook::class, PluginSettings::class);
        $plugins->publishHook(self::NAME, SinglePageHook::class, PluginPage::class);

        DatabaseSettings::configure($plugins->getSettings(self::NAME));
        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'maint');
        $this->loadRoutesFrom(__DIR__ . '/../routes/web.php');
    }
}
