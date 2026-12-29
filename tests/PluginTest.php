<?php

namespace DRP\Maint\Tests;

use DRP\Maint\{DatabaseSettings, DatabaseUpgradeController, PluginMenu, SettingsController};
use App\Models\User;
use DRP\Maint\{PluginProvider, PluginPage, PluginSettings, MaintenanceDatabase, ItemController};
use Illuminate\Config\Repository;
use Illuminate\Contracts\Auth\Access\Gate as GateContract;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Facade, Gate};
use LibreNMS\Interfaces\Plugins\PluginManagerInterface;
use PHPUnit\Framework\TestCase;

final class PluginTest extends TestCase
{
    private const WINDOW = ['starts_at' => '2026-12-28T10:30', 'ends_at' => '2026-12-28T11:30'];

    private Application $app;
    private PluginManagerInterface $plugins;
    private User $user;
    private bool $allowed = true;

    protected function setUp(): void
    {
        $this->app = $app = new Application(dirname(__DIR__));
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($app);
        $app->instance('config', new Repository([
            'app' => ['locale' => 'en', 'fallback_locale' => 'en', 'timezone' => 'UTC'],
            'maint' => ['connection' => ['driver' => 'sqlite', 'database' => ':memory:']],
            'cache' => ['default' => 'array', 'stores' => ['array' => ['driver' => 'array']]],
            'database' => ['default' => 'test', 'connections' => [
                'test' => ['driver' => 'sqlite', 'database' => ':memory:'],
            ]],
            'view' => ['paths' => [__DIR__ . '/views'], 'compiled' => $app->basePath('.phpunit.cache/views')],
            'session' => ['driver' => 'array'],
        ]));
        $app->instance('request', Request::create('/'));
        foreach ([
            \Illuminate\Filesystem\FilesystemServiceProvider::class,
            \Illuminate\Database\DatabaseServiceProvider::class,
            \Illuminate\Cache\CacheServiceProvider::class,
            \Illuminate\Translation\TranslationServiceProvider::class,
            \Illuminate\Validation\ValidationServiceProvider::class,
            \Illuminate\View\ViewServiceProvider::class,
            \Illuminate\Session\SessionServiceProvider::class,
            \Illuminate\Foundation\Providers\FoundationServiceProvider::class,
        ] as $provider) {
            $app->register($provider);
        }
        $this->user = new User(['username' => 'Operator']);
        $app->instance(GateContract::class, new \Illuminate\Auth\Access\Gate($app, fn () => $this->user));
        Gate::before(fn () => $this->allowed);
        $this->plugins = $this->createStub(PluginManagerInterface::class);
        $this->plugins->method('pluginEnabled')->willReturn(true);
        $app->instance(PluginManagerInterface::class, $this->plugins);
        $app->register(PluginProvider::class);
        $app->boot();
        $app['router']->get('plugin/{plugin}', fn () => 'Plugin')->name('plugin.page');
        $app['router']->get('plugin/settings/{plugin}', fn () => 'Settings')->name('plugin.settings');
        $app["router"]->get("device/{device}", fn () => "Device")->name("device.overview");
        $app["router"]->get("alert-schedule", fn () => "Schedules")->name("alert-schedule.index");
        $app['router']->getRoutes()->refreshNameLookups();
        self::assertSame(':memory:', DB::connection('maint')->getDatabaseName());
    }

    private function renderPage(): string
    {
        $page = (new PluginPage)->handle();

        return view($page['content_view'], $page['settings'])->render();
    }

    private function renderItems(string $kind): string
    {
        return (new ItemController($this->plugins))->index($kind)->render();
    }

    public function testDatabaseSetup(): void
    {
        self::assertStringContainsString("/plugin/settings/maintenance-todos", $this->renderPage());
        self::assertStringContainsString('Open Database Settings', $this->renderItems('notice'));
        $settings = (new PluginSettings)->handle();
        self::assertStringContainsString('Run Database Upgrade', view($settings['content_view'], $settings['settings'])->render());
        self::assertSame(MaintenanceDatabase::Pending, MaintenanceDatabase::status());
        self::assertSame(MaintenanceDatabase::Ready, MaintenanceDatabase::upgrade());
        self::assertSame(MaintenanceDatabase::Ready, MaintenanceDatabase::upgrade());
        self::assertFalse(DB::connection()->getSchemaBuilder()->hasTable('maint_items'));
        DB::connection('maint')->getSchemaBuilder()->drop('maint_items');
        self::assertSame(MaintenanceDatabase::Inconsistent, MaintenanceDatabase::status());
    }

    public function testItems(): void
    {
        MaintenanceDatabase::upgrade();
        $controller = new ItemController($this->plugins);
        foreach (['notice' => '<switch>', 'todo' => 'Check uplink'] as $kind => $message) {
            $response = $controller->store(Request::create('/', 'POST', compact('kind', 'message') + self::WINDOW));
            self::assertSame(route("maint.items." . $kind), $response->getTargetUrl());
        }
        $html = $this->renderItems('notice');
        self::assertStringContainsString('&lt;switch&gt;', $html);
        self::assertStringNotContainsString('Check uplink', $html);
        self::assertStringNotContainsString('Add to-do', $html);
        $todos = $this->renderItems('todo');
        self::assertStringContainsString('Check uplink', $todos);
        self::assertStringNotContainsString('&lt;switch&gt;', $todos);
        self::assertStringNotContainsString('Post notice', $todos);
        self::assertSame(route('maint.items.todo'), $controller->complete(2)->getTargetUrl());
        self::assertSame(route('maint.items.notice'), $controller->complete(1)->getTargetUrl());
        self::assertStringContainsString('No open to-dos', $this->renderItems('todo'));
        self::assertSame(2, DB::connection('maint')->table('maint_items')->count());
    }

    public function testNavigationAndSeparateForms(): void
    {
        MaintenanceDatabase::upgrade();
        $page = $this->renderPage();
        self::assertStringNotContainsString('<form', $page);
        self::assertMatchesRegularExpression('/>Plugin<.*>Maintenance Notices<.*>To-Dos<.*>History<.*>Settings</s', $page);
        foreach (['notice' => 'Post notice', 'todo' => 'Add to-do'] as $kind => $button) {
            $url = route('maint.items.' . $kind);
            self::assertStringContainsString($url, $page);
            $html = $this->app['router']->getRoutes()->match(Request::create($url))->run()->render();
            self::assertStringContainsString($button, $html);
            self::assertStringNotContainsString('Buy Me a Coffee', $html);
            self::assertSame(1, substr_count($html, 'aria-current="page"'));
        }
    }

    public function testAdminOnly(): void
    {
        $this->allowed = false;
        self::assertFalse((new PluginPage)->authorize());
        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        (new ItemController($this->plugins))->complete(1);
    }

    public function testDeviceTasks(): void
    {
        MaintenanceDatabase::upgrade();
        DB::statement('CREATE TABLE devices (device_id INTEGER PRIMARY KEY, hostname TEXT)');
        DB::table('devices')->insert(['device_id' => 17, 'hostname' => 'edge.example']);
        $controller = new ItemController($this->plugins);
        $post = fn ($kind) => $controller->store(Request::create('/', 'POST', [
            ...self::WINDOW, 'kind' => $kind, 'message' => 'Check fiber', 'device_id' => '17',
        ]));
        $post('notice');
        $post('todo');
        $items = DB::connection('maint')->table('maint_items');
        self::assertSame(17, (clone $items)->where('kind', 'notice')->value('device_id'));
        self::assertSame(17, (clone $items)->where('kind', 'todo')->value('device_id'));
        $html = $this->renderItems('notice');
        self::assertStringContainsString('edge.example', $html);
        self::assertStringContainsString('/device/17', $html);
        DB::table('devices')->delete();
        self::assertStringContainsString('Device unavailable', $this->renderItems('todo'));
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $post('todo');
    }

    public function testUpgradeRetainsTasks(): void
    {
        $db = DB::connection('maint');
        (require __DIR__ . '/../database/migrations/2026_12_24_000001_create_maint_items_table.php')->up();
        $db->statement('CREATE TABLE maint_migrations (migration TEXT, batch INTEGER)');
        $db->table('maint_migrations')->insert(['migration' => '2026_12_24_000001_create_maint_items_table', 'batch' => 1]);
        $db->table('maint_items')->insert(['kind' => 'todo', 'message' => 'Original task']);
        self::assertSame(MaintenanceDatabase::Pending, MaintenanceDatabase::status());
        self::assertSame(MaintenanceDatabase::Ready, MaintenanceDatabase::upgrade());
        self::assertStringContainsString('Original task', $this->renderItems('todo'));
        self::assertNull($db->table('maint_items')->first()->device_id);
    }

    public function testMenuAndSettingsRequireAdministrator(): void
    {
        $menu = new PluginMenu();
        $settings = new PluginSettings();
        self::assertTrue($menu->authorize());
        self::assertTrue($settings->authorize());
        [$view, $data] = $menu->handle(PluginProvider::NAME);
        self::assertStringContainsString('/plugin/maintenance-todos', view($view, $data)->render());
        $this->allowed = false;
        self::assertFalse($menu->authorize());
        self::assertFalse($settings->authorize());
    }

    public function testMigrationCheckIsReadOnlyAndUpgradeReportsSuccess(): void
    {
        $controller = new DatabaseUpgradeController($this->plugins);
        $response = $controller->check();
        self::assertSame(route('plugin.settings', ['plugin' => PluginProvider::NAME]), $response->getTargetUrl());
        self::assertStringContainsString(MaintenanceDatabase::Pending->value, session('maint_error'));
        self::assertFalse(DB::connection('maint')->getSchemaBuilder()->hasTable('maint_migrations'));
        $controller->upgrade();
        self::assertStringContainsString(MaintenanceDatabase::Ready->value, session('maint_success'));
        self::assertSame(MaintenanceDatabase::Ready, MaintenanceDatabase::status());
    }

    public function testMissingDatabaseAndConcurrentUpgrade(): void
    {
        $lock = \Illuminate\Support\Facades\Cache::lock('maint:database-upgrade', 60);
        self::assertTrue($lock->get());
        try {
            self::assertSame(MaintenanceDatabase::Busy, MaintenanceDatabase::upgrade());
        } finally {
            $lock->release();
        }
        config(['database.connections.maint.database' => '']);
        self::assertSame(MaintenanceDatabase::Missing, MaintenanceDatabase::upgrade());
    }

    public function testFailedProbeDiscardsTemporaryCredentials(): void
    {
        config(['maint.connection.driver' => 'invalid-test-driver']);
        (new SettingsController($this->plugins))->credentials(Request::create('/', 'POST', [
            'host' => 'localhost', 'port' => 3306, 'database' => 'plugins',
            'username' => 'operator', 'password' => 'private',
        ]));
        self::assertNull(config('database.connections.maint_probe'));
        self::assertStringContainsString('Existing settings were kept', session('maint_error'));
        self::assertStringNotContainsString('private', session('maint_error'));
    }

    public function testSavingSettingsPreservesOtherKeys(): void
    {
        DB::statement('CREATE TABLE plugins (plugin_id INTEGER PRIMARY KEY, version INTEGER, plugin_name TEXT, settings TEXT)');
        DB::table('plugins')->insert(['version' => 2, 'plugin_name' => PluginProvider::NAME, 'settings' => '{"other":true}']);
        DatabaseSettings::save(['database_auth' => 'encrypted']);
        self::assertSame(['other' => true, 'database_auth' => 'encrypted'],
            json_decode(DB::table('plugins')->value('settings'), true));
    }

    public function testAuthorAndFundingOnlyOnPluginPage(): void
    {
        $settings = (new PluginSettings)->handle();
        $page = $this->renderPage();
        $settingsHtml = view($settings['content_view'], $settings['settings'])->render();
        foreach ([
            'Daryl Peterson',
            'v' . PluginProvider::VERSION,
            'https://github.com/daryl-peterson/librenms-maint',
            'https://github.com/sponsors/daryl-peterson',
            'https://buymeacoffee.com/daryl.peterson',
            'alt="Buy Me a Coffee"',
        ] as $detail) {
            self::assertStringContainsString($detail, $page);
            self::assertStringNotContainsString($detail, $settingsHtml);
        }
    }

    public function testDashboardWidgets(): void
    {
        $widgets = \App\Http\Controllers\DashboardController::listWidgets();
        self::assertSame('Active Maintenance Notices', $widgets['maint-notices']);
        self::assertSame('Open To-Dos', $widgets['maint-todos']);
        $notices = app(\DRP\Maint\NoticeWidget::class);
        $todos = app(\DRP\Maint\TodoWidget::class);
        self::assertStringContainsString('database settings', $notices->getView(request()));
        MaintenanceDatabase::upgrade();
        $controller = new ItemController($this->plugins);
        foreach (['notice' => 'Fiber work', 'todo' => 'Check rack'] as $kind => $message) {
            $controller->store(Request::create('/', 'POST', compact('kind', 'message') + self::WINDOW));
        }
        $html = $notices->getView(request())->render();
        self::assertStringContainsString(route("maint.items.notice"), $html);
        self::assertStringContainsString('Fiber work', $html);
        self::assertStringContainsString('No device could be verified', $html);
        self::assertStringNotContainsString('Check rack', $html);
        self::assertStringNotContainsString('<form', $html);
        $html = $todos->getView(request())->render();
        self::assertStringContainsString(route("maint.items.todo"), $html);
        self::assertStringContainsString('Check rack', $html);
        self::assertStringNotContainsString('Fiber work', $html);
        self::assertStringNotContainsString('Reminder', $html);
        $controller->complete(1);
        $controller->complete(2);
        self::assertStringContainsString('No active notices', $notices->getView(request())->render());
        self::assertStringContainsString('No open to-dos', $todos->getView(request())->render());
        $this->allowed = false;
        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        $todos->getView(request());
    }

    public function testReminderTracksNativeMaintenanceStatus(): void
    {
        MaintenanceDatabase::upgrade();
        DB::statement('CREATE TABLE devices (device_id INTEGER PRIMARY KEY, hostname TEXT, location_id INTEGER)');
        DB::table('devices')->insert(['device_id' => 17, 'hostname' => 'edge.example']);
        DB::statement('CREATE TABLE alert_schedule (schedule_id INTEGER PRIMARY KEY, start TEXT, end TEXT, behavior INTEGER, recurring INTEGER, recurring_day TEXT)');
        DB::statement('CREATE TABLE alert_schedulables (schedule_id INTEGER, alert_schedulable_type TEXT, alert_schedulable_id INTEGER)');
        DB::statement('CREATE TABLE locations (id INTEGER PRIMARY KEY)');
        DB::statement('CREATE TABLE device_groups (id INTEGER PRIMARY KEY)');
        (new ItemController($this->plugins))->store(Request::create('/', 'POST', [
            ...self::WINDOW, 'kind' => 'notice', 'message' => 'Upgrade', 'device_id' => 17,
        ]));
        $render = function () {
            $this->app->forgetInstance(\LibreNMS\Cache\DeviceMaintenanceCache::class);

            return app(\DRP\Maint\NoticeWidget::class)->getView(request())->render();
        };
        self::assertStringContainsString('No maintenance window covers', $render());
        DB::table('alert_schedule')->insert([
            'schedule_id' => 1, 'start' => '2026-12-28 10:00:00', 'end' => '2026-12-28 12:00:00',
            'behavior' => 1, 'recurring' => 0,
        ]);
        self::assertStringContainsString('No maintenance window covers', $render());
        DB::table('alert_schedulables')->insert([
            'schedule_id' => 1, 'alert_schedulable_type' => (new \App\Models\Device)->getMorphClass(),
            'alert_schedulable_id' => 17,
        ]);
        self::assertStringNotContainsString('Reminder', $render());
        self::assertStringContainsString('LibreNMS maintenance #1', $render());
        config(['app.timezone' => 'America/Chicago']);
        self::assertStringNotContainsString('LibreNMS maintenance #1', $render());
        DB::table('alert_schedule')->update(['start' => '2026-12-28 16:30:00', 'end' => '2026-12-28 17:30:00']);
        self::assertStringContainsString('LibreNMS maintenance #1', $render());
        config(['app.timezone' => 'UTC']);
        DB::table('alert_schedule')->update(['behavior' => 2, 'start' => '2026-12-28 10:00:00', 'end' => '2026-12-28 12:00:00']);
        self::assertStringNotContainsString('Reminder', $render());
        DB::table('alert_schedule')->update(['behavior' => 3]);
        self::assertStringContainsString('still runs alerts', $render());
        DB::table('alert_schedule')->update(['behavior' => 1, 'start' => '2026-12-28 10:45:00']);
        self::assertStringContainsString('No maintenance window covers', $render());
        DB::table('alert_schedule')->update(['start' => '2026-12-01 10:00:00', 'recurring' => 1, 'recurring_day' => '2']);
        self::assertStringNotContainsString('LibreNMS maintenance #1', $render());
        DB::table('alert_schedule')->update(['recurring_day' => '1']);
        self::assertStringContainsString('LibreNMS maintenance #1', $render());
        DB::table('locations')->insert(['id' => 2]);
        DB::table('devices')->update(['location_id' => 2]);
        DB::table('alert_schedulables')->update(['alert_schedulable_type' => (new \App\Models\Location)->getMorphClass(), 'alert_schedulable_id' => 2]);
        self::assertStringContainsString('LibreNMS maintenance #1', $render());
        DB::statement('CREATE TABLE device_group_device (device_group_id INTEGER, device_id INTEGER)');
        DB::table('device_groups')->insert(['id' => 2]);
        DB::table('device_group_device')->insert(['device_group_id' => 2, 'device_id' => 17]);
        DB::table('alert_schedulables')->update(['alert_schedulable_type' => (new \App\Models\DeviceGroup)->getMorphClass()]);
        self::assertStringContainsString('LibreNMS maintenance #1', $render());
        DB::table('alert_schedule')->delete();
        self::assertStringNotContainsString('LibreNMS maintenance #1', $render());
    }

    public function testNoticeWindowValidationAndPublication(): void
    {
        MaintenanceDatabase::upgrade();
        $controller = new ItemController($this->plugins);
        $input = ['kind' => 'notice', 'message' => 'Upgrade'];
        foreach ([[], ['ends_at' => self::WINDOW['starts_at']] + self::WINDOW, ['starts_at' => '2026-12-29T12:00'] + self::WINDOW] as $dates) {
            try {
                $controller->store(Request::create('/', 'POST', $input + $dates));
                self::fail('Invalid window saved');
            } catch (\Illuminate\Validation\ValidationException $error) {
                self::assertArrayHasKey('ends_at', $error->errors());
            }
        }
        $controller->store(Request::create('/', 'POST', $input + ['starts_at' => '2026-12-27T23:00'] + self::WINDOW));
        $progress = new \DRP\Maint\ProgressController($this->plugins);
        self::assertStringContainsString('2026-12-27T23:00', $progress->show(1)->render());
        $progress->store($this->publication('test'), 1);
        self::assertSame('2026-12-28 10:30:00', DB::connection('maint')->table('maint_items')->value('starts_at'));
        self::assertStringNotContainsString('datetime-local', $this->renderItems('todo'));
    }

    public function testMigrationRestoresExistingWindow(): void
    {
        MaintenanceDatabase::upgrade();
        $db = DB::connection('maint');
        $migration = require __DIR__ . '/../database/migrations/2026_12_28_000001_add_notice_windows.php';
        $migration->down();
        $db->table('maint_items')->insert(['kind' => 'notice', 'message' => 'Existing']);
        $db->table('maint_updates')->insert(['item_id' => 1, 'status' => 'scheduled', 'body' => 'Public',
            'created_at' => now(), 'starts_at' => '2026-12-28 10:30:00', 'ends_at' => '2026-12-28 11:30:00']);
        $migration->up();
        self::assertSame('2026-12-28 11:30:00', $db->table('maint_items')->value('ends_at'));
    }

    public function testHistoryOnlyShowsFinishedWorkNewestFirst(): void
    {
        $controller = new ItemController($this->plugins);
        $render = fn () => $controller->history(Request::create(route('maint.items.history')))->render();
        self::assertStringContainsString('Open Database Settings', $render());
        MaintenanceDatabase::upgrade();
        self::assertStringContainsString('No closed notices', $render());
        DB::statement('CREATE TABLE devices (device_id INTEGER PRIMARY KEY, hostname TEXT)');
        DB::table('devices')->insert(['device_id' => 17, 'hostname' => 'edge.example']);
        foreach (['notice' => '<splice>', 'todo' => 'Verify link'] as $kind => $message) {
            $controller->store(Request::create('/', 'POST', compact('kind', 'message') + self::WINDOW + ['device_id' => 17]));
        }
        $controller->complete(2);
        self::assertStringNotContainsString('splice', $render());
        DB::connection('maint')->table('maint_items')->where('id', 2)->update(['completed_at' => '2020-05-01 10:00:00']);
        $controller->complete(1);
        $html = $render();
        self::assertMatchesRegularExpression('/Closed maintenance notice.*&lt;splice&gt;.*Completed to-do.*Verify link/s', $html);
        self::assertStringContainsString('2020-05-01 10:00:00', $html);
        self::assertStringContainsString('/device/17', $html);
        self::assertStringContainsString('Reopen notice', $html);
        self::assertStringContainsString('Reopen to-do', $html);
        self::assertStringContainsString(route('maint.items.reopen', 1), $html);
        self::assertStringContainsString(route('maint.items.reopen', 2), $html);
        self::assertStringNotContainsString('Reminder', $html);
        $this->allowed = false;
        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        $render();
    }

    public function testHistoryPaginationBreaksTimestampTiesById(): void
    {
        MaintenanceDatabase::upgrade();
        $controller = new ItemController($this->plugins);
        foreach (range(1, 26) as $id) {
            DB::connection('maint')->table('maint_items')->insert([
                'kind' => 'todo', 'message' => "Task [$id]", 'completed_at' => '2026-01-01 12:00:00',
            ]);
        }
        $first = $controller->history(Request::create('/'))->render();
        self::assertStringContainsString('Task [26]', $first);
        self::assertStringNotContainsString('Task [1]', $first);
        self::assertStringContainsString('?page=2', $first);
        $last = $controller->history(Request::create('/?page=2'))->render();
        self::assertStringContainsString('Task [1]', $last);
        self::assertStringNotContainsString('Task [2]', $last);
        self::assertStringContainsString('Newer', $last);
    }

    public function testReopenRestoresOriginalItemsOnPagesAndWidgets(): void
    {
        MaintenanceDatabase::upgrade();
        $controller = new ItemController($this->plugins);
        $table = DB::connection('maint')->table('maint_items');
        foreach (['notice' => \DRP\Maint\NoticeWidget::class, 'todo' => \DRP\Maint\TodoWidget::class] as $kind => $widget) {
            $message = "Restore $kind";
            $id = $table->insertGetId(compact('kind', 'message') + ['completed_at' => now()]);
            $route = $this->app['router']->getRoutes()->match(Request::create(route('maint.items.reopen', $id), 'POST'));
            self::assertSame(route('maint.items.' . $kind), $route->run()->getTargetUrl());
            self::assertStringContainsString($message, $this->renderItems($kind));
            $html = app($widget)->getView(request())->render();
            self::assertStringContainsString($message, $html);
            if ($kind === 'notice') {
                self::assertStringContainsString('Reminder', $html);
            }
            self::assertStringNotContainsString($message, $controller->history(request())->render());
            $controller->reopen($id);
            self::assertNull((clone $table)->find($id)->completed_at);
            $controller->complete($id);
            self::assertStringContainsString($message, $controller->history(request())->render());
        }
        self::assertSame(2, DB::connection('maint')->table('maint_items')->count());
    }

    public function testReopenRequiresAdmin(): void
    {
        $this->allowed = false;
        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        (new ItemController($this->plugins))->reopen(1);
    }

    public function testEditingActiveItemsAndChangingDevice(): void
    {
        MaintenanceDatabase::upgrade();
        DB::statement('CREATE TABLE devices (device_id INTEGER PRIMARY KEY, hostname TEXT)');
        DB::table('devices')->insert([
            ['device_id' => 17, 'hostname' => 'edge.example'],
            ['device_id' => 18, 'hostname' => 'core.example'],
        ]);
        $controller = new ItemController($this->plugins);
        foreach (['notice', 'todo'] as $kind) {
            $id = DB::connection('maint')->table('maint_items')->insertGetId([
                'kind' => $kind, 'message' => '<original>', 'device_id' => 17, 'created_at' => '2025-01-01 00:00:00',
            ]);
            $url = route('maint.items.edit', $id);
            self::assertStringContainsString($url, $this->renderItems($kind));
            $html = $this->app['router']->getRoutes()->match(Request::create($url))->run()->render();
            self::assertStringContainsString('&lt;original&gt;', $html);
            self::assertStringContainsString('value="17" selected>edge.example', $html);
            self::assertStringContainsString('Save changes', $html);
            self::assertStringContainsString('Cancel', $html);
            $update = Request::create(route('maint.items.update', $id), 'PATCH', [
                ...self::WINDOW, 'message' => "Updated $kind", 'device_id' => 18, 'kind' => 'invalid',
            ]);
            $this->app->instance('request', $update);
            $response = $this->app['router']->getRoutes()->match($update)->run();
            self::assertSame(route('maint.items.' . $kind), $response->getTargetUrl());
            $row = DB::connection('maint')->table('maint_items')->find($id);
            self::assertSame("Updated $kind", $row->message);
            self::assertSame(18, $row->device_id);
            self::assertSame('2025-01-01 00:00:00', $row->created_at);
            $controller->update(Request::create('/', 'PATCH', [...self::WINDOW, 'message' => 'General', 'device_id' => null]), $id);
            self::assertNull(DB::connection('maint')->table('maint_items')->find($id)->device_id);
        }
        self::assertSame(2, DB::connection('maint')->table('maint_items')->count());
    }

    public function testClosedItemCannotBeChangedByAnOldForm(): void
    {
        MaintenanceDatabase::upgrade();
        $controller = new ItemController($this->plugins);
        $controller->store(Request::create('/', 'POST', [...self::WINDOW, 'kind' => 'notice', 'message' => 'Original']));
        $controller->complete(1);
        try {
            $controller->update(Request::create('/', 'PATCH', ['message' => 'Changed']), 1);
            self::fail('Closed notice was editable');
        } catch (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException) {
            self::assertSame('Original', DB::connection('maint')->table('maint_items')->value('message'));
        }
        $this->expectException(\Symfony\Component\HttpKernel\Exception\NotFoundHttpException::class);
        $controller->edit(request(), 1);
    }

    public function testEditingRequiresAdmin(): void
    {
        $this->allowed = false;
        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        (new ItemController($this->plugins))->update(request(), 1);
    }

    public function testDeleteRequiresReviewAndOnlyRemovesTheSelectedItem(): void
    {
        MaintenanceDatabase::upgrade();
        $controller = new ItemController($this->plugins);
        $table = DB::connection('maint')->table('maint_items');
        $controller->store(Request::create('/', 'POST', ['kind' => 'todo', 'message' => 'Keep']));
        foreach (['notice', 'todo'] as $kind) {
            foreach ([false, true] as $closed) {
                $controller->store(Request::create('/', 'POST', [...self::WINDOW, 'kind' => $kind, 'message' => '<review>']));
                $id = (clone $table)->max('id');
                if ($closed) {
                    $controller->complete($id);
                }
                $list = $closed ? $controller->history(request())->render() : $this->renderItems($kind);
                $url = route('maint.items.confirm-delete', $id);
                self::assertStringContainsString($url, $list);
                $view = $this->app['router']->getRoutes()->match(Request::create($url))->run();
                $html = $view->render();
                $back = route('maint.items.' . ($closed ? 'history' : $kind));
                self::assertStringContainsString('&lt;review&gt;', $html);
                self::assertStringContainsString('href="' . $back . '">Cancel', $html);
                self::assertStringContainsString('Delete permanently', $html);
                self::assertSame(2, $table->count());
                $request = Request::create(route('maint.items.destroy', $id), 'DELETE', [
                    'confirm' => 'yes', 'revision' => $view->getData()['revision'],
                ]);
                $this->app->instance('request', $request);
                $response = $this->app['router']->getRoutes()->match($request)->run();
                self::assertSame($back, $response->getTargetUrl());
                self::assertSame(['Keep'], $table->pluck('message')->all());
            }
        }
    }

    public function testMissingConfirmationAndStaleReviewCannotDelete(): void
    {
        MaintenanceDatabase::upgrade();
        $controller = new ItemController($this->plugins);
        $controller->store(Request::create('/', 'POST', ['kind' => 'todo', 'message' => 'Original']));
        $fields = ['revision' => $controller->confirmDelete(1)->getData()['revision']];
        try {
            $controller->destroy(Request::create('/', 'DELETE', $fields), 1);
            self::fail('Deletion must require confirmation');
        } catch (\Illuminate\Validation\ValidationException $error) {
            self::assertArrayHasKey('confirm', $error->errors());
        }
        $controller->update(Request::create('/', 'PATCH', ['message' => 'Changed']), 1);
        $response = $controller->destroy(Request::create('/', 'DELETE', $fields + ['confirm' => 'yes']), 1);
        self::assertSame(route('maint.items.confirm-delete', 1), $response->getTargetUrl());
        self::assertStringContainsString('Changed', $controller->confirmDelete(1)->render());
        $this->allowed = false;
        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        $controller->destroy(request(), 1);
    }

    private function customerPage(): \Illuminate\Http\Response
    {
        return (new \DRP\Maint\PublicStatusController())($this->plugins);
    }

    private function publication(string $body, string $status = 'scheduled'): Request
    {
        return Request::create('/', 'POST', [
            'audience' => 'public', 'title' => 'North district', 'body' => $body,
            'status' => $status, 'starts_at' => '2026-12-28T10:30', 'ends_at' => '2026-12-28T11:30',
        ]);
    }

    public function testCustomerTimelineIsOptInAndSeparateFromInternalWork(): void
    {
        self::assertSame(503, $this->customerPage()->status());
        MaintenanceDatabase::upgrade();
        $items = new ItemController($this->plugins);
        $progress = new \DRP\Maint\ProgressController($this->plugins);
        $items->store(Request::create('/', 'POST', [...self::WINDOW, 'kind' => 'notice', 'message' => 'Private router name']));
        $items->store(Request::create('/', 'POST', ['kind' => 'todo', 'message' => 'Private checklist']));
        self::assertStringContainsString('Publish customer update', $progress->show(1)->render());
        $progress->store(Request::create('/', 'POST', ['audience' => 'internal', 'body' => 'Staff log']), 1);
        self::assertStringContainsString('No active or upcoming', $this->customerPage()->getContent());
        $progress->store($this->publication('Brief interruption'), 1);
        $progress->store($this->publication('Testing <fiber>', 'working'), 1);
        $admin = $progress->show(1)->render();
        self::assertStringContainsString('Staff log', $admin);
        self::assertStringContainsString('Remove from public page', $admin);
        $this->allowed = false;
        $page = $this->customerPage();
        self::assertSame(200, $page->status());
        self::assertStringContainsString('no-store', $page->headers->get('Cache-Control'));
        $html = $page->getContent();
        foreach (['Private router name', 'Private checklist', 'Staff log', '<fiber>', '<form'] as $private) {
            self::assertStringNotContainsString($private, $html);
        }
        foreach (['North district', 'In progress', 'Testing &lt;fiber&gt;', 'Brief interruption', '10:30'] as $expected) {
            self::assertStringContainsString($expected, $html);
        }
        $this->allowed = true;
        $items->complete(1);
        self::assertStringContainsString('Maintenance completed', $this->customerPage()->getContent());
        self::assertStringNotContainsString('Publish customer update', $progress->show(1)->render());
        $items->reopen(1);
        self::assertStringNotContainsString('North district', $this->customerPage()->getContent());
        $progress->store($this->publication('Rescheduled'), 1);
        self::assertStringNotContainsString('Brief interruption', $this->customerPage()->getContent());
        $progress->withdraw(1);
        self::assertStringNotContainsString('Rescheduled', $this->customerPage()->getContent());
        self::assertStringContainsString('Rescheduled', $progress->show(1)->render());
    }

    public function testOnlyAdminsCanPostUpdates(): void
    {
        $this->allowed = false;
        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        (new \DRP\Maint\ProgressController($this->plugins))->store($this->publication('test'), 1);
    }

    public function testTodosCannotBePublished(): void
    {
        MaintenanceDatabase::upgrade();
        (new ItemController($this->plugins))->store(Request::create('/', 'POST', ['kind' => 'todo', 'message' => 'Checklist']));
        $this->expectException(\Symfony\Component\HttpKernel\Exception\NotFoundHttpException::class);
        (new \DRP\Maint\ProgressController($this->plugins))->store($this->publication('test'), 1);
    }

    public function testPublicWindowMustEndAfterStart(): void
    {
        MaintenanceDatabase::upgrade();
        $request = $this->publication('test');
        $request->merge(['ends_at' => '2026-12-28T09:30']);
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        (new \DRP\Maint\ProgressController($this->plugins))->store($request, 1);
    }

    public function testBrandingUploadPreviewPublicPageAndRemoval(): void
    {
        MaintenanceDatabase::upgrade();
        DB::statement('CREATE TABLE plugins (plugin_id INTEGER PRIMARY KEY, version INTEGER, plugin_name TEXT, settings TEXT)');
        DB::table('plugins')->insert(['version' => 2, 'plugin_name' => PluginProvider::NAME, 'settings' => '{"database_auth":"private-login"}']);
        $read = fn () => json_decode(DB::table('plugins')->value('settings'), true);
        $controller = new SettingsController($this->plugins);
        $file = \Illuminate\Http\UploadedFile::fake()->image('brand.png', 960, 320);
        $controller->branding(Request::create('/', 'POST', ['company_name' => 'Fiber & <Co>'], [], ['logo' => $file]));
        $settings = $read();
        self::assertSame('private-login', $settings['database_auth']);
        self::assertStringStartsWith('data:image/png;base64,', $settings['company_logo']);
        $size = getimagesizefromstring(base64_decode(explode(',', $settings['company_logo'])[1]));
        self::assertSame([480, 160], array_slice($size, 0, 2));
        $data = (new PluginSettings)->handle($settings);
        $database = view($data['content_view'], $data['settings'])->render();
        self::assertStringNotContainsString('Save branding', $database);
        self::assertStringContainsString(route('maint.appearance'), $database);
        $this->plugins->method('getSettings')->willReturnCallback($read);
        $preview = $controller->appearance()->render();
        self::assertStringContainsString($settings['company_logo'], $preview);
        self::assertStringContainsString(route('maint.public'), $preview);
        $html = $this->customerPage()->getContent();
        self::assertStringContainsString('Fiber &amp; &lt;Co&gt;', $html);
        self::assertStringContainsString($settings['company_logo'], $html);
        self::assertStringNotContainsString('private-login', $html);
        $controller->branding(Request::create('/', 'POST', ['company_name' => 'New name']));
        self::assertSame($settings['company_logo'], $read()['company_logo']);
        $controller->branding(Request::create('/', 'POST', ['company_name' => '', 'remove_logo' => '1']));
        self::assertStringNotContainsString('<div class="brand">', $this->customerPage()->getContent());
    }

    public function testRejectInvalidLogo(): void
    {
        $file = \Illuminate\Http\UploadedFile::fake()->createWithContent('logo.png', 'invalid');
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        (new SettingsController($this->plugins))->branding(Request::create('/', 'POST', ['company_name' => 'Test'], [], ['logo' => $file]));
    }

    public function testBrandingRequiresAdmin(): void
    {
        $this->allowed = false;
        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        (new SettingsController($this->plugins))->branding(request());
    }
    public function testPublicColorsAndValidation(): void
    {
        MaintenanceDatabase::upgrade();
        DB::statement('CREATE TABLE plugins (plugin_id INTEGER PRIMARY KEY, version INTEGER, plugin_name TEXT, settings TEXT)');
        DB::table('plugins')->insert(['version' => 2, 'plugin_name' => PluginProvider::NAME, 'settings' => '{}']);
        $this->plugins->method('getSettings')->willReturnCallback(fn () => json_decode(DB::table('plugins')->value('settings'), true));
        $controller = new SettingsController($this->plugins);
        self::assertStringContainsString('background:#f4f7fa', $this->customerPage()->getContent());
        $colors = ['background' => '#123456', 'text' => '#eeeeee', 'card' => '#234567'];
        $save = fn ($palette) => $controller->branding(Request::create('/', 'POST', ['company_name' => 'Fiber', 'colors' => $palette]));
        self::assertSame(route('maint.appearance'), $save($colors)->getTargetUrl());
        $preview = $controller->appearance()->render();
        $html = $this->customerPage()->getContent();
        foreach ($colors as $color) {
            self::assertStringContainsString($color, $preview);
            self::assertStringContainsString($color, $html);
        }
        self::assertStringContainsString('Restore default colors', $preview);
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $save(['background' => '#000000;display:none']);
    }

    public function testAnonymousFeedOnlyShowsCurrentlyPublishedData(): void
    {
        $feed = fn () => $this->app['router']->getRoutes()->match(Request::create('/maintenance-status/json'))->run();
        self::assertSame(503, $feed()->status());
        MaintenanceDatabase::upgrade();
        self::assertSame([], $feed()->getData(true)['notices']);
        $this->plugins->method('getSettings')->willReturn(['company_name' => 'Fiber', 'database_auth' => 'private-login']);
        $items = new ItemController($this->plugins);
        $progress = new \DRP\Maint\ProgressController($this->plugins);
        foreach (['notice', 'todo', 'notice'] as $kind) {
            $items->store(Request::create('/', 'POST', [...self::WINDOW, 'kind' => $kind, 'message' => 'private-message']));
        }
        $progress->store(Request::create('/', 'POST', ['audience' => 'internal', 'body' => 'private-note']), 1);
        $progress->store($this->publication('Starting soon'), 1);
        $progress->store($this->publication('Work started', 'working'), 1);
        $progress->store($this->publication('Tomorrow'), 3);
        $this->allowed = false;
        $response = $feed();
        self::assertSame(200, $response->status());
        self::assertSame('application/json', $response->headers->get('Content-Type'));
        self::assertStringNotContainsString('private-', $response->getContent());
        $data = $response->getData(true);
        self::assertSame('Fiber', $data['branding']['company_name']);
        self::assertSame(['working', 'scheduled'], array_column($data['notices'], 'status'));
        self::assertSame(['Work started', 'Starting soon'], array_column($data['notices'][0]['updates'], 'message'));
        self::assertSame('2026-12-28T10:30:00+00:00', $data['notices'][0]['starts_at']);
        $this->allowed = true;
        $progress->withdraw(3);
        $items->complete(1);
        self::assertSame(['completed'], array_column($feed()->getData(true)['notices'], 'status'));
        DB::connection('maint')->table('maint_items')->where('id', 1)->update(['completed_at' => now()->subDays(8)]);
        self::assertSame([], $feed()->getData(true)['notices']);
    }

    public function testScheduleImportStaysPrivateAndChecksTargets(): void
    {
        MaintenanceDatabase::upgrade();
        DB::statement('CREATE TABLE devices (device_id INTEGER PRIMARY KEY, hostname TEXT, location_id INTEGER)');
        DB::statement('CREATE TABLE alert_schedule (schedule_id INTEGER PRIMARY KEY, title TEXT, start TEXT, end TEXT, behavior INTEGER, recurring INTEGER, recurring_day TEXT)');
        DB::statement('CREATE TABLE alert_schedulables (schedule_id INTEGER, alert_schedulable_type TEXT, alert_schedulable_id INTEGER)');
        DB::statement('CREATE TABLE locations (id INTEGER PRIMARY KEY)');
        DB::statement('CREATE TABLE device_groups (id INTEGER PRIMARY KEY)');
        DB::table('devices')->insert(['device_id' => 17, 'hostname' => 'private.example']);
        DB::table('alert_schedule')->insert([
            'schedule_id' => 1, 'title' => 'Private schedule', 'start' => '2098-01-01 10:00:00',
            'end' => '2098-01-31 11:00:00', 'behavior' => 1, 'recurring' => 1,
        ]);
        DB::table('alert_schedulables')->insert([
            'schedule_id' => 1, 'alert_schedulable_type' => (new \App\Models\Device)->getMorphClass(),
            'alert_schedulable_id' => 17,
        ]);
        $url = route('maint.items.import', ['schedule_id' => 1]);
        $run = function ($method, $params = []) use ($url) {
            $request = Request::create($url, $method, $params);
            $this->app->instance('request', $request);

            return $this->app['router']->getRoutes()->match($request)->run();
        };
        $html = $run('GET')->render();
        self::assertStringContainsString('2098-01-01T11:00', $html);
        self::assertStringContainsString('private.example', $html);
        $fields = ['device_id' => 17, 'starts_at' => '2098-01-01T10:00', 'ends_at' => '2098-01-01T11:00'];
        foreach ([['device_id' => 18], ['ends_at' => '2098-01-01T11:01']] as $invalid) {
            try {
                $run('POST', $invalid + $fields);
                self::fail('Invalid schedule imported');
            } catch (\Illuminate\Validation\ValidationException $error) {
                self::assertArrayHasKey('schedule_id', $error->errors());
            }
        }
        $run('POST', $fields);
        self::assertStringContainsString('Private schedule', $this->renderItems('notice'));
        self::assertStringNotContainsString('Private schedule', $this->customerPage()->getContent());
        self::assertSame(0, DB::connection('maint')->table('maint_updates')->count());
        DB::table('alert_schedule')->update(['recurring' => 0, 'end' => '2098-01-02 11:00:00']);
        self::assertStringContainsString('2098-01-02T11:00', $run('GET')->render());
        $longer = ['ends_at' => '2098-01-02T11:00'] + $fields;
        $run('POST', $longer);
        self::assertSame(2, DB::connection('maint')->table('maint_items')->count());
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $run('POST', $fields);
    }

    public function testImpactOverdueQuickUpdateAndCompletion(): void
    {
        MaintenanceDatabase::upgrade();
        $items = new ItemController($this->plugins);
        $items->store(Request::create('/', 'POST', [...self::WINDOW, 'kind' => 'notice', 'message' => 'Private device']));
        $progress = new \DRP\Maint\ProgressController($this->plugins);
        $post = $this->publication('Repairing fiber', 'working');
        $post->merge(['impact' => 'outage', 'quick' => 1, 'starts_at' => '2020-01-01T09:00', 'ends_at' => '2020-01-01T10:00']);
        self::assertStringEndsWith('#notice-1', $progress->store($post, 1)->getTargetUrl());
        self::assertStringContainsString('Quick update', $this->renderItems('notice'));
        self::assertStringContainsString('Overdue', $this->renderItems('notice'));
        $page = $this->customerPage()->getContent();
        self::assertStringContainsString('Overdue', $page);
        self::assertStringContainsString('Outage', $page);
        $post->merge(['audience' => 'complete', 'impact' => 'invalid', 'body' => 'Do not publish']);
        try {
            $progress->store($post, 1);
            self::fail('Invalid impact was published');
        } catch (\Illuminate\Validation\ValidationException $error) {
            self::assertArrayHasKey('impact', $error->errors());
        }
        self::assertNull(DB::connection('maint')->table('maint_items')->value('completed_at'));
        self::assertStringNotContainsString('Do not publish', $this->customerPage()->getContent());
        $post->merge(['audience' => 'complete', 'impact' => 'none', 'body' => 'Service restored']);
        $progress->store($post, 1);
        $page = $this->customerPage()->getContent();
        self::assertStringNotContainsString('Overdue', $page);
        self::assertStringContainsString('Service restored', $page);
        self::assertStringContainsString('Earlier updates (1)', $page);
        $response = (new \DRP\Maint\PublicStatusController())->feed($this->plugins);
        $notice = $response->getData(true)['notices'][0];
        self::assertSame('completed', $notice['status']);
        self::assertFalse($notice['overdue']);
        self::assertSame(['none', 'outage'], array_column($notice['updates'], 'impact'));
        self::assertStringNotContainsString('Private device', $response->getContent());
        self::assertStringContainsString('Service restored', $progress->show(1)->render());
    }

    private function finishCommand(string $command = 'package:discover', int $code = 0): string
    {
        $output = new \Symfony\Component\Console\Output\BufferedOutput();
        $this->app['events']->dispatch(new \Illuminate\Console\Events\CommandFinished(
            $command, new \Symfony\Component\Console\Input\ArrayInput([]), $output, $code
        ));

        return $output->fetch();
    }

    public function testDiscoveryClearsCacheMissingAnyMaintenanceRoute(): void
    {
        $this->app->instance('routes.cached', true);
        $router = $this->app['router'];
        $routes = $router->getRoutes()->getRoutesByName();
        $names = array_filter(array_keys($routes), fn ($name) => str_starts_with($name, 'maint.')
            || str_starts_with($name, 'widget.maint-'));
        self::assertContains('maint.appearance', $names);
        self::assertContains('maint.feed', $names);
        $files = $this->createMock(\Illuminate\Filesystem\Filesystem::class);
        $files->method('exists')->willReturn(true);
        $files->expects(self::exactly(count($names)))->method('delete')
            ->with($this->app->getCachedRoutesPath())->willReturn(true);
        $this->app->instance('files', $files);

        foreach ($names as $missing) {
            $cached = new \Illuminate\Routing\RouteCollection();
            foreach ($routes as $name => $route) {
                if ($name !== $missing) {
                    $cached->add($route);
                }
            }
            $router->setRoutes($cached);
            self::assertSame('', $this->finishCommand(), $missing);
        }
    }

    public function testDiscoveryPreservesCurrentCacheAndIgnoresUnrelatedCommands(): void
    {
        $files = $this->createMock(\Illuminate\Filesystem\Filesystem::class);
        $files->expects(self::never())->method('delete');
        $files->method('exists')->willReturn(true);
        $this->app->instance('files', $files);
        $this->app->instance('routes.cached', true);
        self::assertSame('', $this->finishCommand());
        $this->app['router']->setRoutes(new \Illuminate\Routing\RouteCollection());
        self::assertSame('', $this->finishCommand('route:cache'));
        self::assertSame('', $this->finishCommand('package:discover', 1));
        $this->app->instance('routes.cached', false);
        self::assertSame('', $this->finishCommand());
    }

    public function testDiscoveryWarnsOnlyWhenStaleCacheRemains(): void
    {
        $this->app->instance('routes.cached', true);
        $this->app['router']->setRoutes(new \Illuminate\Routing\RouteCollection());
        $files = $this->createMock(\Illuminate\Filesystem\Filesystem::class);
        $files->method('exists')->willReturn(false, true, true);
        $files->expects(self::once())->method('delete')->willReturn(false);
        $this->app->instance('files', $files);
        self::assertSame('', $this->finishCommand());
        self::assertStringContainsString('./lnms route:clear', $this->finishCommand());
    }
}
