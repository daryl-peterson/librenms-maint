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
    private ?int $restrictedDevice = null;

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
        Gate::before(fn ($user, $ability, $args) => $this->allowed && !($ability === 'view'
            && $this->restrictedDevice !== null && ($args[0]->device_id ?? null) === $this->restrictedDevice));
        $this->plugins = $this->createStub(PluginManagerInterface::class);
        $this->plugins->method('pluginEnabled')->willReturn(true);
        $app->instance(PluginManagerInterface::class, $this->plugins);
        $app->register(PluginProvider::class);
        $app->boot();
        DB::statement('CREATE TABLE users (user_id INTEGER PRIMARY KEY, username TEXT, realname TEXT, email TEXT, enabled INTEGER)');
        $app['router']->get('plugin/{plugin}', fn () => 'Plugin')->name('plugin.page');
        $app['router']->get('plugin/settings/{plugin}', fn () => 'Settings')->name('plugin.settings');
        $app['router']->get('select/targets', fn () => 'Targets')->name('ajax.select.devices-groups-locations');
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
            $response = $controller->store(Request::create('/', 'POST', compact('kind', 'message') + ['title' => $kind === 'notice' ? '<switch>' : '<uplink>'] + self::WINDOW));
            self::assertSame(route("maint.items." . $kind), $response->getTargetUrl());
        }
        $html = $this->renderItems('notice');
        self::assertStringContainsString('&lt;switch&gt;', $html);
        self::assertStringNotContainsString('Check uplink', $html);
        self::assertStringNotContainsString('Add to-do', $html);
        $todos = $this->renderItems('todo');
        self::assertStringContainsString('&lt;uplink&gt;', $todos);
        self::assertStringNotContainsString('Check uplink', $todos);
        self::assertStringNotContainsString('&lt;switch&gt;', $todos);
        self::assertStringNotContainsString('name="message"', $todos);
        $add = $this->workflowRequest('items.todo', 'GET', ['add' => 1])->render();
        self::assertStringContainsString('&lt;switch&gt;', $add);
        self::assertStringNotContainsString('<switch>', $add);
        $this->workflowRequest('items.todo');
        self::assertStringNotContainsString('Save and Publish', $todos);
        self::assertSame(route('maint.items.todo'), $controller->complete(2)->getTargetUrl());
        self::assertSame(route('maint.items.notice'), $controller->complete(1)->getTargetUrl());
        $empty = $this->renderItems('todo');
        self::assertStringContainsString('No open tasks', $empty);
        self::assertStringNotContainsString('<thead>', $empty);
        self::assertStringContainsString('class="maint-counts"', $empty);
        self::assertSame(2, DB::connection('maint')->table('maint_items')->count());
    }

    public function testNavigationAndSeparateForms(): void
    {
        MaintenanceDatabase::upgrade();
        $page = $this->renderPage();
        self::assertStringNotContainsString('<form', $page);
        self::assertMatchesRegularExpression('/>Plugin<.*>Notices<.*>To-Do<.*>Calendar<.*>History<.*Resources.*>Circuits<.*>Power<.*fa-cog.*>Audit Log<.*>Branding<.*>Database<.*>Notifications<.*>Reports<.*>Subscriptions<.*>Templates</s', $page);
        self::assertSame(3, substr_count($page, 'data-toggle="dropdown"'));
        self::assertStringNotContainsString('btn-sm dropdown-toggle', $page);
        self::assertMatchesRegularExpression('~Notices <span class="caret".*?>Notices<.*?>To-Do<.*?</ul>~s', $page);
        self::assertStringContainsString('title="Settings" aria-label="Settings"', $page);
        foreach (['items.notice' => 'Notices', 'items.todo' => 'To-Do', 'circuits' => 'Circuits', 'power-providers' => 'Power', 'automation' => 'Notifications'] as $route => $label) {
            $nav = explode('</nav>', $this->workflowRequest($route)->render())[0];
            [$desktop, $mobile] = explode('<details class="maint-mobile-nav">', $nav);
            foreach ([$desktop, $mobile] as $layout) {
                self::assertSame(1, substr_count($layout, 'aria-current="page"'));
                self::assertMatchesRegularExpression('~aria-current="page"\s*>' . $label . '</a>~', $layout);
            }
            self::assertStringContainsString('<span>' . $label . ' <i class="fa fa-chevron-down"', $mobile);
            self::assertSame(2, substr_count($mobile, '<details class="maint-mobile-group"'));
            self::assertMatchesRegularExpression('~Resources</strong>.*Circuits</a>.*Power</a>.*Emergency export</a>.*Settings</strong>.*Database</a>~s', $mobile);
            self::assertStringContainsString('Emergency export', $mobile);
            self::assertStringContainsString('Database', $mobile);
            self::assertStringContainsString('dropdown-toggle pagemenu-selected', $nav);
            self::assertStringNotContainsString('/providers', $nav);
        }
        $add = $this->workflowRequest('items.notice', 'GET', ['add' => 1])->render();
        self::assertStringContainsString('Save and Publish', $add);
        self::assertStringContainsString('Internal Maintenance Description (Required)', $add);
        self::assertStringContainsString('placeholder="Describe the planned work', $add);
        self::assertStringContainsString('Cancel', $add);
        self::assertStringNotContainsString('Save and Publish', $this->workflowRequest('items.notice')->render());
        foreach (['notice' => 'Add new notice', 'todo' => 'Add new to-do'] as $kind => $button) {
            $url = route('maint.items.' . $kind);
            self::assertStringContainsString($url, $page);
            $html = $this->app['router']->getRoutes()->match(Request::create($url))->run()->render();
            self::assertStringContainsString('title="' . $button . '" aria-label="' . $button . '"', $html);
            self::assertStringContainsString('fa fa-plus', $html);
            self::assertStringNotContainsString('Buy Me a Coffee', $html);
            self::assertSame(2, substr_count($html, 'aria-current="page"'));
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
            ...self::WINDOW, 'title' => 'North district', 'kind' => $kind, 'message' => 'Check fiber', 'device_id' => '17',
        ]));
        $post('notice');
        $post('todo');
        $items = DB::connection('maint')->table('maint_items');
        self::assertSame(17, (clone $items)->where('kind', 'notice')->value('device_id'));
        self::assertSame(17, (clone $items)->where('kind', 'todo')->value('device_id'));
        $html = $this->renderItems('notice');
        self::assertStringContainsString('edge.example', $html);
        self::assertStringContainsString('/device/17', $html);
        foreach ([$html, $this->renderItems('todo')] as $page) {
            self::assertStringContainsString(route('maint.circuits', ['device' => 17]), $page);
        }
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
        self::assertStringContainsString('To-Do #1', $this->renderItems('todo'));
        self::assertStringContainsString('Original task', $this->workflowRequest('items.todo', 'GET', ['view' => 1])->render());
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
        self::assertStringContainsString('v' . PluginProvider::VERSION, $settingsHtml);
        self::assertStringContainsString('v' . PluginProvider::VERSION, $page);
        self::assertStringContainsString(MaintenanceDatabase::status()->value, $settingsHtml);
        foreach ([
            'Daryl Peterson',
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
        self::assertSame('Open To-Do List', $widgets['maint-todos']);
        $notices = app(\DRP\Maint\NoticeWidget::class);
        $todos = app(\DRP\Maint\TodoWidget::class);
        self::assertStringContainsString('database settings', $notices->getView(request()));
        MaintenanceDatabase::upgrade();
        $controller = new ItemController($this->plugins);
        foreach (['notice' => 'Fiber work', 'todo' => 'Check rack'] as $kind => $message) {
            $controller->store(Request::create('/', 'POST', compact('kind', 'message') + ['title' => 'North district'] + self::WINDOW));
        }
        $html = $notices->getView(request())->render();
        self::assertStringContainsString(route("maint.items.notice"), $html);
        self::assertStringContainsString('href="' . route('maint.progress.show', 1) . '">North district</a>', $html);
        self::assertStringNotContainsString('Fiber work', $html);
        self::assertStringNotContainsString('No device could be verified', $html);
        self::assertStringNotContainsString('Check rack', $html);
        self::assertStringNotContainsString('<form', $html);
        $html = $todos->getView(request())->render();
        self::assertStringContainsString(route("maint.items.todo"), $html);
        self::assertStringNotContainsString('Check rack', $html);
        self::assertStringContainsString(route('maint.items.todo', ['view' => 2]), $html);
        self::assertStringNotContainsString('Fiber work', $html);
        self::assertStringNotContainsString('Reminder', $html);
        $controller->complete(1);
        $controller->complete(2);
        self::assertStringContainsString('No active notices', $notices->getView(request())->render());
        self::assertStringContainsString('No open tasks', $todos->getView(request())->render());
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
            ...self::WINDOW, 'title' => 'North district', 'kind' => 'notice', 'message' => 'Upgrade', 'device_id' => 17,
        ]));
        $render = function () {
            $this->app->forgetInstance(\LibreNMS\Cache\DeviceMaintenanceCache::class);

            return $this->renderItems('notice');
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
        $controller->store(Request::create('/', 'POST', $input + ['starts_at' => '2026-12-27T23:00'] + ['title' => 'North district'] + self::WINDOW));
        $progress = new \DRP\Maint\ProgressController($this->plugins);
        self::assertStringContainsString('2026-12-27T23:00', $progress->show(1)->render());
        $progress->store($this->publication('test'), 1);
        self::assertSame('2026-12-28 10:30:00', DB::connection('maint')->table('maint_items')->value('starts_at'));
        self::assertStringNotContainsString('datetime-local', $this->renderItems('todo'));
    }

    public function testNoticeEditorPreviewAndPublication(): void
    {
        MaintenanceDatabase::upgrade();
        $db = DB::connection('maint');
        $index = $this->renderItems('notice');
        self::assertStringNotContainsString('Save and Publish', $index);
        self::assertStringContainsString(route('maint.items.notice', ['add' => 1]), $index);
        $create = $this->workflowRequest('items.notice', 'GET', ['add' => 1])->render();
        self::assertStringContainsString('Save and Publish', $create);
        self::assertStringContainsString('Confirm and publish', $create);
        self::assertSame(1, substr_count($create, 'name="starts_at"'));
        $form = self::WINDOW + ['kind' => 'notice', 'message' => 'PRIVATE staff note', 'tasks' => 'PRIVATE checklist',
            'customer_editor' => 1, 'service' => 'Fiber network', 'title' => 'Fiber access', 'body' => 'Planned interruption', 'area' => 'West',
            'impact' => 'degraded', 'status' => 'scheduled', 'restoration_at' => null];
        $preview = $this->workflowRequest('items.preview', 'POST', $form);
        self::assertStringContainsString('Planned interruption', $preview->getContent());
        self::assertStringContainsString('Scheduled', $preview->getContent());
        self::assertStringNotContainsString('PRIVATE', $preview->getContent());
        self::assertSame(0, $db->table('maint_items')->count());
        self::assertSame(0, $db->table('maint_updates')->count());
        self::assertSame(0, $db->table('maint_deliveries')->count());
        $this->workflowRequest('items.store', 'POST', $form + ['publish_token' => $preview->headers->get('X-Maint-Preview')]);
        self::assertSame(2, $db->table('maint_items')->count());
        $page = $this->customerPage()->getContent();
        self::assertStringContainsString('Planned interruption', $page);
        self::assertStringNotContainsString('PRIVATE', $page);
        $index = $this->renderItems('notice');
        self::assertStringNotContainsString('Save and Publish', $index);
        self::assertStringContainsString(route('maint.items.edit', 1), $index);
        $edit = $this->workflowRequest('items.edit', 'GET', [], 1)->render();
        self::assertStringContainsString('Planned interruption', $edit);
        self::assertStringContainsString(route('maint.items.preview', 1), $edit);
        $form['body'] = 'New planned interruption';
        unset($form['tasks']);
        $this->workflowRequest('items.update', 'PATCH', $form, 1);
        self::assertStringNotContainsString('New planned interruption', $this->customerPage()->getContent());
        self::assertStringContainsString('New planned interruption', $this->workflowRequest('items.edit', 'GET', [], 1)->render());
        $preview = $this->workflowRequest('items.preview', 'POST', $form, 1);
        self::assertStringContainsString('Earlier updates', $preview->getContent());
        $this->workflowRequest('items.update', 'PATCH', $form + ['publish_token' => $preview->headers->get('X-Maint-Preview')], 1);
        self::assertStringContainsString('New planned interruption', $this->customerPage()->getContent());
        self::assertSame(2, $db->table('maint_updates')->where('published', true)->count());
    }

    public function testEditorCompletionRequiresReviewAndChecklistConsent(): void
    {
        $this->planSetup();
        $form = self::WINDOW + ['title' => 'Network', 'message' => 'Internal', 'customer_editor' => 1,
            'body' => 'All service restored', 'status' => 'completed', 'close_private' => '0'];
        $this->workflowRequest('items.store', 'POST', self::WINDOW + [
            'kind' => 'notice', 'title' => 'Work', 'message' => 'Private', 'tasks' => 'Inspect router',
        ]);
        $edit = $this->workflowRequest('items.edit', 'GET', [], 1)->render();
        foreach (['value="completed"', 'name="close_unfinished"', 'Close without publishing'] as $label) {
            self::assertStringContainsString($label, $edit);
        }
        self::assertStringNotContainsString('value="completed"', $this->workflowRequest('items.notice', 'GET', ['add' => 1])->render());
        foreach (['items.preview' => 'close_unfinished', 'items.update' => 'publish_token'] as $route => $key) {
            try {
                $this->workflowRequest($route, $route === 'items.update' ? 'PATCH' : 'POST', $form, 1);
                self::fail('Unconfirmed completion');
            } catch (\Illuminate\Validation\ValidationException $e) {
                self::assertArrayHasKey($key, $e->errors());
            }
        }
        $form['close_unfinished'] = 1;
        $review = $this->workflowRequest('items.preview', 'POST', $form, 1);
        self::assertStringContainsString('All service restored', $review->getContent());
        self::assertStringContainsString('Completed', $review->getContent());
        $db = DB::connection('maint');
        self::assertNull($db->table('maint_items')->find(1)->completed_at);
        self::assertSame(0, $db->table('maint_updates')->count());
        $form['publish_token'] = $review->headers->get('X-Maint-Preview');
        $result = $this->workflowRequest('items.update', 'PATCH', $form, 1);
        self::assertSame(route('maint.items.history'), $result->getTargetUrl());
        self::assertNotNull($db->table('maint_items')->find(1)->completed_at);
        self::assertNull($db->table('maint_items')->find(2)->completed_at);
        self::assertSame('completed', \DRP\Maint\MaintenanceJobs::latest(1)->status);
        self::assertStringContainsString('All service restored', $this->customerPage()->getContent());
    }

    public function testPrivateEditorCloseIsBoundToPreviewAndSuppressesCustomerMail(): void
    {
        $this->planSetup();
        $this->saveRules(['customer' => ['scheduled', 'completed']]);
        $form = self::WINDOW + ['title' => 'Fiber', 'message' => 'Internal', 'recipients' => 'one@example.net'];
        $this->workflowRequest('items.store', 'POST', ['kind' => 'notice'] + $form);
        $this->workflowRequest('progress.store', 'POST', self::WINDOW + [
            'audience' => 'public', 'status' => 'scheduled', 'body' => 'Earlier public update',
        ], 1);
        $db = DB::connection('maint');
        self::assertSame(1, $db->table('maint_deliveries')->count());
        $form += ['customer_editor' => 1, 'status' => 'completed', 'body' => '', 'close_private' => '1'];
        $preview = fn () => $this->workflowRequest('items.preview', 'POST', $form, 1);
        $review = $preview();
        self::assertSame('', $review->getContent());
        try {
            $this->workflowRequest('items.update', 'PATCH', ['close_private' => '0', 'body' => 'Changed',
                'publish_token' => $review->headers->get('X-Maint-Preview')] + $form, 1);
            self::fail('Changed closure action accepted');
        } catch (\Illuminate\Validation\ValidationException $e) {
            self::assertArrayHasKey('publish_token', $e->errors());
        }
        $this->workflowRequest('items.update', 'PATCH', ['publish_token' => $preview()->headers->get('X-Maint-Preview')] + $form, 1);
        self::assertNotNull($db->table('maint_items')->find(1)->completed_at);
        self::assertSame(1, $db->table('maint_updates')->count());
        self::assertSame(0, $db->table('maint_deliveries')->count());
        self::assertSame('completed', $this->workflowRequest('feed')->getData(true)['notices'][0]['status']);
    }

    public function testNoticeEditorRejectsChangedAndReusedPreviews(): void
    {
        MaintenanceDatabase::upgrade();
        $db = DB::connection('maint');
        $form = self::WINDOW + ['kind' => 'notice', 'message' => 'Private text', 'title' => 'Network',
            'body' => 'Brief outage', 'status' => 'scheduled'];
        $this->workflowRequest('items.store', 'POST', $form);
        $preview = $this->workflowRequest('items.preview', 'POST', $form, 1);
        $form['publish_token'] = $preview->headers->get('X-Maint-Preview');
        foreach ([['body' => 'Changed'], []] as $change) {
            try {
                $this->workflowRequest('items.update', 'PATCH', $change + $form, 1);
                self::fail('The update had no valid preview');
            } catch (\Illuminate\Validation\ValidationException $error) {
                self::assertArrayHasKey('publish_token', $error->errors());
            }
        }
        self::assertSame(0, $db->table('maint_updates')->count());
    }

    public function testEditorPreviewExpiresAndRejectsStaleOrReplayedRequests(): void
    {
        $this->planSetup();
        $db = DB::connection('maint');
        $this->saveRules(['customer' => ['scheduled']]);
        $form = self::WINDOW + ['kind' => 'notice', 'message' => 'Private', 'title' => 'Upgrade',
            'customer_editor' => 1, 'status' => 'scheduled', 'body' => 'Brief outage', 'recipients' => 'customer@example.net'];
        $preview = fn ($id = null) => $this->workflowRequest('items.preview', 'POST', $form, $id)->headers->get('X-Maint-Preview');
        $reject = function ($token, $id = null) use ($form) {
            try {
                $this->workflowRequest($id ? 'items.update' : 'items.store', $id ? 'PATCH' : 'POST',
                    $form + ['publish_token' => $token], $id);
                self::fail('Invalid preview accepted');
            } catch (\Illuminate\Validation\ValidationException $error) {
                self::assertArrayHasKey('publish_token', $error->errors());
            }
        };
        $token = $preview();
        self::assertSame(0, $db->table('maint_deliveries')->count());
        try {
            \Carbon\Carbon::setTestNow(now()->addMinutes(31));
            $reject($token);
        } finally {
            \Carbon\Carbon::setTestNow();
        }
        $token = $preview();
        $this->workflowRequest('items.store', 'POST', $form + ['publish_token' => $token]);
        $reject($token);
        self::assertSame(1, $db->table('maint_items')->count());
        self::assertSame(1, $db->table('maint_deliveries')->count());
        $token = $preview(1);
        $db->table('maint_items')->where('id', 1)->update(['title' => 'Concurrent edit']);
        $reject($token, 1);
        self::assertSame('Concurrent edit', $db->table('maint_items')->value('title'));
        self::assertSame(1, $db->table('maint_updates')->count());
    }

    public function testPrivateEditorDraftPreservesExactMinutesAndNeedsMessageToPublish(): void
    {
        MaintenanceDatabase::upgrade();
        $form = ['kind' => 'notice', 'title' => 'Maintenance', 'message' => 'Private notes',
            'starts_at' => '2026-12-31T01:00', 'ends_at' => '2026-12-31T02:17',
            'customer_editor' => 1, 'body' => null, 'status' => 'scheduled'];
        $this->workflowRequest('items.store', 'POST', $form);
        foreach (['items.edit', 'progress.show'] as $route) {
            $html = $this->workflowRequest($route, 'GET', [], 1)->render();
            self::assertStringContainsString('value="2026-12-31T02:17"', $html);
            self::assertSame(1, substr_count($html, 'name="ends_at"'));
        }
        self::assertSame(0, DB::connection('maint')->table('maint_updates')->count());
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $this->workflowRequest('items.preview', 'POST', $form, 1);
    }

    public function testNoticeDetailsUpgradePreservesPrivateAndPublishedData(): void
    {
        MaintenanceDatabase::upgrade();
        $db = DB::connection('maint');
        $name = '2026_12_31_000001_add_notice_details';
        (require __DIR__ . "/../database/migrations/$name.php")->down();
        $db->table('maint_migrations')->where('migration', $name)->delete();
        foreach (['notice', 'notice', 'todo'] as $kind) {
            $db->table('maint_items')->insert(['kind' => $kind, 'message' => 'Private server']);
        }
        foreach (['Original', 'Revised', 'Withdrawn'] as $title) {
            $db->table('maint_updates')->insert([
                'item_id' => 1, 'title' => $title, 'area' => 'West', 'published' => $title !== 'Withdrawn',
                'body' => 'Work', 'status' => 'scheduled', 'created_at' => now(),
            ]);
        }
        self::assertSame(MaintenanceDatabase::Pending, MaintenanceDatabase::status());
        self::assertSame(MaintenanceDatabase::Ready, MaintenanceDatabase::upgrade());
        self::assertSame(['Revised', 'Maintenance #2', null], $db->table('maint_items')->orderBy('id')->pluck('title')->all());
        self::assertSame('West', $db->table('maint_items')->find(1)->area);
        self::assertSame('Private server', $db->table('maint_items')->find(2)->message);
        self::assertSame(['Original', 'Revised', 'Withdrawn'], $db->table('maint_updates')->orderBy('id')->pluck('title')->all());
    }

    public function testNoticeDetailsArePublishedOnlyWithCustomerUpdates(): void
    {
        $this->planSetup();
        $base = self::WINDOW + ['kind' => 'notice', 'message' => 'Private host'];
        try {
            $this->workflowRequest('items.store', 'POST', $base);
            self::fail('A notice requires a title');
        } catch (\Illuminate\Validation\ValidationException $e) {
            self::assertArrayHasKey('title', $e->errors());
        }
        $details = ['title' => 'Server upgrade', 'service' => 'FTP <files>', 'area' => 'West'];
        $this->workflowRequest('items.store', 'POST', $base + $details);
        $page = $this->workflowRequest('progress.show', 'GET', [], 1)->render();
        self::assertStringContainsString('FTP &lt;files&gt;', $page);
        self::assertStringContainsString('Server upgrade', $this->renderItems('notice'));
        $edit = $this->workflowRequest('items.edit', 'GET', [], 1)->render();
        self::assertStringContainsString('value="FTP &lt;files&gt;"', $edit);
        self::assertStringContainsString('value="Server upgrade"', $edit);
        self::assertStringContainsString(route('maint.items.edit', 1), $page);
        foreach (array_keys($details) as $field) {
            self::assertStringNotContainsString('name="' . $field . '"', $page);
        }
        $post = self::WINDOW + ['status' => 'scheduled', 'body' => 'Planned', 'title' => 'Ignored', 'area' => 'Ignored'];
        $preview = $this->workflowRequest('progress.store', 'POST', ['audience' => 'preview'] + $post, 1);
        self::assertStringContainsString('FTP &lt;files&gt;', $preview->getContent());
        $feed = fn () => $this->workflowRequest('feed')->getData(true)['notices'];
        self::assertSame([], $feed());
        $this->workflowRequest('progress.store', 'POST', ['audience' => 'public'] + $post, 1);
        $published = $feed()[0];
        self::assertSame($details, array_intersect_key($published, $details));
        $this->workflowRequest('items.update', 'PATCH', $base + ['title' => 'Revised', 'service' => 'Web', 'area' => null], 1);
        self::assertSame($published, $feed()[0]);
        $this->workflowRequest('progress.store', 'POST', ['audience' => 'public', 'quick' => 1] + $post, 1);
        $current = $feed()[0];
        self::assertSame('Revised', $current['title']);
        self::assertSame('Web', $current['service']);
        self::assertNull($current['area']);
        self::assertSame('FTP <files>', DB::connection('maint')->table('maint_updates')->find(1)->service);
        self::assertStringNotContainsString('Private host', $this->customerPage()->getContent());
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
            $controller->store(Request::create('/', 'POST', compact('kind', 'message') + ['title' => 'North district'] + self::WINDOW + ['device_id' => 17]));
        }
        $controller->complete(2);
        self::assertStringNotContainsString('splice', $render());
        DB::connection('maint')->table('maint_items')->where('id', 2)->update(['completed_at' => '2020-05-01 10:00:00']);
        $controller->complete(1);
        $html = $render();
        self::assertMatchesRegularExpression('/Closed maintenance notice.*&lt;splice&gt;.*Completed to-do.*Verify link/s', $html);
        self::assertSame(2, substr_count($html, 'class="list-group-item history-card"'));
        self::assertSame(2, substr_count($html, 'class="history-actions"'));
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
            self::assertStringContainsString($message, $kind === 'notice' ? $this->renderItems($kind) : $this->workflowRequest('items.todo', 'GET', ['view' => $id])->render());
            $html = app($widget)->getView(request())->render();
            self::assertStringContainsString($kind === 'notice' ? "Notice #$id" : "To-Do #$id", $html);
            self::assertStringContainsString($kind === 'notice' ? route('maint.progress.show', $id) : route('maint.items.todo', ['view' => $id]), $html);
            self::assertStringNotContainsString($message, $html);
            self::assertStringNotContainsString('Reminder', $html);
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
            $list = $this->renderItems($kind);
            self::assertStringContainsString($url, $list);
            $editLabel = $kind === 'notice' ? 'Edit notice' : 'Edit to-do';
            self::assertStringContainsString('title="' . $editLabel . '" aria-label="' . $editLabel . '"', $list);
            self::assertStringContainsString('fa fa-pencil', $list);
            if ($kind === 'notice') {
                self::assertStringContainsString('<th scope="col" aria-sort="none"><button type="button" class="btn btn-link">Status', $list);
                self::assertStringContainsString('href="' . $url . '" title="Edit notice"', $list);
                self::assertStringContainsString('aria-controls="details-' . $id . '"', $list);
                self::assertStringNotContainsString('Save and Publish', $list);
            }
            $html = $this->app['router']->getRoutes()->match(Request::create($url))->run()->render();
            self::assertSame($kind === 'notice', str_contains($html, 'Internal Maintenance Description (Required)'));
            self::assertStringContainsString('&lt;original&gt;', $html);
            self::assertStringContainsString('value="17" selected>edge.example', $html);
            self::assertStringContainsString('Save changes', $html);
            self::assertStringContainsString('Cancel', $html);
            $update = Request::create(route('maint.items.update', $id), 'PATCH', [
                'revision' => $this->revision($id),
                ...self::WINDOW, 'title' => 'North district', 'message' => "Updated $kind", 'device_id' => 18, 'kind' => 'invalid',
            ]);
            $this->app->instance('request', $update);
            $response = $this->app['router']->getRoutes()->match($update)->run();
            self::assertSame(route('maint.items.' . $kind), $response->getTargetUrl());
            $row = DB::connection('maint')->table('maint_items')->find($id);
            self::assertSame("Updated $kind", $row->message);
            self::assertSame(18, $row->device_id);
            self::assertSame('2025-01-01 00:00:00', $row->created_at);
            $controller->update(Request::create('/', 'PATCH', ['revision' => $this->revision($id), ...self::WINDOW, 'title' => 'North district', 'message' => 'General', 'device_id' => null]), $id);
            self::assertNull(DB::connection('maint')->table('maint_items')->find($id)->device_id);
        }
        self::assertSame(2, DB::connection('maint')->table('maint_items')->count());
    }

    public function testClosedItemCannotBeChangedByAnOldForm(): void
    {
        MaintenanceDatabase::upgrade();
        $controller = new ItemController($this->plugins);
        $controller->store(Request::create('/', 'POST', [...self::WINDOW, 'title' => 'North district', 'kind' => 'notice', 'message' => 'Original']));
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
                $controller->store(Request::create('/', 'POST', [...self::WINDOW, 'title' => 'North district', 'kind' => $kind, 'message' => '<review>']));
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
                self::assertStringContainsString('href="' . $back . '" title="Cancel"', $html);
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
        $controller->update(Request::create('/', 'PATCH', ['revision' => $this->revision(1), 'message' => 'Changed']), 1);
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

    private function publication(string $body, string $status = 'scheduled', int $id = 1): Request
    {
        return Request::create('/', 'POST', [
            'revision' => $this->allowed && MaintenanceDatabase::status() === MaintenanceDatabase::Ready
                && DB::connection('maint')->table('maint_items')->find($id) ? $this->revision($id) : '',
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
        $items->store(Request::create('/', 'POST', [...self::WINDOW, 'title' => 'North district', 'kind' => 'notice', 'message' => 'Private router name']));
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
            $items->store(Request::create('/', 'POST', [...self::WINDOW, 'title' => 'North district', 'kind' => $kind, 'message' => 'private-message']));
        }
        $progress->store(Request::create('/', 'POST', ['audience' => 'internal', 'body' => 'private-note']), 1);
        $progress->store($this->publication('Starting soon'), 1);
        $progress->store($this->publication('Work started', 'working'), 1);
        $progress->store($this->publication('Tomorrow', 'scheduled', 3), 3);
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
        $items->store(Request::create('/', 'POST', [...self::WINDOW, 'title' => 'North district', 'kind' => 'notice', 'message' => 'Private device']));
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
        $post->merge(['revision' => $this->revision(1), 'audience' => 'complete', 'impact' => 'none', 'body' => 'Service restored']);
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

    private function revision(int $id): string
    {
        $row = DB::connection('maint')->table('maint_items')->find($id);

        return \DRP\Maint\Workflow::revision($row, \DRP\Maint\MaintenanceJobs::latest($id));
    }

    private function workflowRequest(string $route, string $method = 'GET', array $data = [], ?int $id = null)
    {
        if ($id && in_array($route, ['items.preview', 'items.update', 'progress.store'], true)
            && $method !== 'GET' && !isset($data['revision'])) {
            $data['revision'] = $this->revision($id);
        }
        if ($route === 'checklist' && isset($data['task']) && !isset($data['revision'])) {
            $data['revision'] = $this->revision($data['task']);
        }
        if ($route === 'templates' && $method === 'POST' && isset($data['id']) && !isset($data['revision'])) {
            $data['revision'] = \DRP\Maint\Workflow::revision(DB::connection('maint')->table('maint_templates')->find($data['id']));
        }
        if ($route === 'native' && $method === 'POST' && ! isset($data['revision'])) {
            $data['revision'] = $this->workflowRequest('native', 'GET', [], $id)->getData()['revision'];
        }
        $request = Request::create(route('maint.' . $route, $id ? [$id] : []), $method, $data);
        $request->setUserResolver(fn () => $this->user);
        $this->app->instance('request', $request);

        return $this->app['router']->getRoutes()->match($request)->run();
    }

    private function nativeFixture(): array
    {
        MaintenanceDatabase::upgrade();
        DB::statement('CREATE TABLE devices (device_id INTEGER PRIMARY KEY, hostname TEXT, location_id INTEGER)');
        DB::statement('CREATE TABLE alert_schedule (schedule_id INTEGER PRIMARY KEY, title TEXT, notes TEXT, start TEXT, end TEXT, behavior INTEGER, recurring INTEGER, recurring_day TEXT)');
        DB::statement('CREATE TABLE alert_schedulables (schedule_id INTEGER, alert_schedulable_type TEXT, alert_schedulable_id INTEGER)');
        DB::statement('CREATE TABLE locations (id INTEGER PRIMARY KEY, location TEXT)');
        DB::statement('CREATE TABLE device_groups (id INTEGER PRIMARY KEY, name TEXT)');
        DB::statement('CREATE TABLE device_group_device (device_group_id INTEGER, device_id INTEGER)');
        DB::table('devices')->insert([
            ['device_id' => 17, 'hostname' => 'edge', 'location_id' => null],
            ['device_id' => 18, 'hostname' => 'core', 'location_id' => 3],
            ['device_id' => 19, 'hostname' => 'gateway', 'location_id' => null],
        ]);
        DB::table('locations')->insert(['id' => 3, 'location' => 'Main office']);
        DB::table('device_groups')->insert(['id' => 4, 'name' => 'Routers']);
        DB::table('device_group_device')->insert(['device_group_id' => 4, 'device_id' => 19]);
        $fields = ['kind' => 'notice', 'title' => 'Router upgrade', 'message' => 'Private repair', 'device_id' => 17,
            'targets' => ['18', 'g4', 'l3'], 'starts_at' => now('UTC')->subHour()->format('Y-m-d\TH:i'),
            'ends_at' => now('UTC')->addMinutes(12)->format('Y-m-d\TH:i')];
        $this->workflowRequest('items.store', 'POST', $fields);

        return ['operation' => 'create', 'confirm' => 1, 'behavior' => '2', 'title' => 'Maintenance'];
    }

    public function testCreateExtendAndEndNativeSchedule(): void
    {
        $create = $this->nativeFixture();
        $page = $this->workflowRequest('native', 'GET', [], 1)->render();
        self::assertStringContainsString('Main office', $page);
        self::assertStringContainsString('Routers', $page);
        $this->workflowRequest('native', 'POST', $create, 1);
        self::assertSame(4, DB::table('alert_schedulables')->count());
        self::assertSame(2, DB::table('alert_schedule')->value('behavior'));
        $html = $this->renderItems('notice');
        self::assertStringContainsString('expires within 15 minutes', $html);
        self::assertStringNotContainsString('Reminder', $html);
        $this->workflowRequest('native', 'POST', ['operation' => 'extend', 'confirm' => 1, 'minutes' => 30], 1);
        $end = DB::table('alert_schedule')->value('end');
        self::assertSame(DB::connection('maint')->table('maint_items')->value('ends_at'), $end);
        self::assertStringNotContainsString('expires within 15 minutes', $this->renderItems('notice'));
        $this->workflowRequest('items.complete', 'POST', [], 1);
        self::assertSame($end, DB::table('alert_schedule')->value('end'));
        $this->workflowRequest('native', 'POST', ['operation' => 'end', 'confirm' => 1], 1);
        self::assertLessThan($end, DB::table('alert_schedule')->value('end'));
        self::assertStringContainsString('Schedule extend', $this->workflowRequest('audit')->render());
        self::assertStringNotContainsString('Private repair', $this->customerPage()->getContent());
    }

    public function testStaleAndMismatchedSchedulesAreNotChanged(): void
    {
        $create = $this->nativeFixture();
        $this->workflowRequest('native', 'POST', $create, 1);
        $revision = $this->workflowRequest('native', 'GET', [], 1)->getData()['revision'];
        $params = ['operation' => 'extend', 'minutes' => 15, 'confirm' => 1, 'revision' => $revision];
        $this->workflowRequest('native', 'POST', $params, 1);
        $stop = DB::table('alert_schedule')->value('end');
        try {
            $this->workflowRequest('native', 'POST', $params, 1);
            self::fail('Extended twice');
        } catch (\Illuminate\Validation\ValidationException $error) {
            self::assertSame($stop, DB::table('alert_schedule')->value('end'));
        }
        DB::table('alert_schedulables')->where('alert_schedulable_id', 17)->delete();
        unset($params['revision']);
        try {
            $this->workflowRequest('native', 'POST', $params, 1);
            self::fail('Changed schedule with mismatched assignments');
        } catch (\Illuminate\Validation\ValidationException $error) {
            self::assertSame($stop, DB::table('alert_schedule')->value('end'));
        }
    }

    public function testNativePermissionCheckedSeparatelyFromPluginAdmin(): void
    {
        $create = $this->nativeFixture();
        $gate = new \Illuminate\Auth\Access\Gate($this->app, fn () => $this->user);
        $gate->before(fn ($user, $ability) => $ability !== 'create');
        Gate::swap($gate);
        try {
            $this->workflowRequest('native', 'POST', $create, 1);
            self::fail('Created schedule without native permission');
        } catch (\Illuminate\Auth\Access\AuthorizationException $error) {
            self::assertSame(0, DB::table('alert_schedule')->count());
        }
    }

    public function testNativeChangesRequirePermissionAndConfirmation(): void
    {
        $create = $this->nativeFixture();
        foreach ([['confirm' => 0], ['behavior' => 99], ['operation' => 'extend', 'minutes' => 999]] as $bad) {
            try {
                $this->workflowRequest('native', 'POST', $bad + $create, 1);
                self::fail('Invalid change accepted');
            } catch (\Illuminate\Validation\ValidationException $error) {
                self::assertNotEmpty($error->errors());
            }
        }
        $this->allowed = false;
        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        $this->workflowRequest('native', 'POST', $create, 1);
    }

    public function testOverlappingNativeScheduleNeedsAcknowledgement(): void
    {
        $create = $this->nativeFixture();
        DB::table('alert_schedule')->insert(['schedule_id' => 9, 'start' => now('UTC')->subMinutes(10),
            'end' => now('UTC')->addMinutes(5), 'recurring' => 0, 'behavior' => 3, 'title' => 'Existing']);
        DB::table('alert_schedulables')->insert(['schedule_id' => 9, 'alert_schedulable_type' => (new \App\Models\Device)->getMorphClass(), 'alert_schedulable_id' => 17]);
        self::assertStringContainsString('Partial overlap', $this->renderItems('notice'));
        try {
            $this->workflowRequest('native', 'POST', $create, 1);
            self::fail('Conflict ignored');
        } catch (\Illuminate\Validation\ValidationException $error) {
            self::assertSame(1, DB::table('alert_schedule')->count());
        }
        $this->workflowRequest('native', 'POST', ['overlap' => 1] + $create, 1);
        self::assertSame(2, DB::table('alert_schedule')->count());
    }

    public function testChecklistAndClosureGuard(): void
    {
        MaintenanceDatabase::upgrade();
        $this->workflowRequest('items.store', 'POST', ['title' => 'North district'] + self::WINDOW + ['kind' => 'notice', 'message' => 'Maintenance', 'tasks' => "Back up\nReboot"]);
        $this->workflowRequest('items.store', 'POST', ['kind' => 'todo', 'message' => 'Verify']);
        $this->workflowRequest('checklist', 'POST', ['operation' => 'attach', 'task' => 4], 1);
        $this->workflowRequest('checklist', 'POST', ['operation' => 'finish', 'task' => 2], 1);
        self::assertStringContainsString('1/3 (33%)', $this->renderItems('notice'));
        self::assertStringNotContainsString('Back up', $this->renderItems('todo'));
        $this->workflowRequest('items.complete', 'POST', [], 3);
        self::assertStringContainsString('2/3 (67%)', $this->renderItems('notice'));
        foreach (['items.complete', 'progress.store'] as $action) {
            try {
                $this->workflowRequest($action, 'POST', self::WINDOW + ['audience' => 'complete', 'title' => 'Fiber', 'status' => 'working', 'body' => 'Done'], 1);
                self::fail('Closed without confirmation');
            } catch (\Illuminate\Validation\ValidationException $error) {
                self::assertArrayHasKey('close_unfinished', $error->errors());
            }
        }
        $this->workflowRequest('checklist', 'POST', ['operation' => 'reopen', 'task' => 2], 1);
        $this->workflowRequest('checklist', 'POST', ['operation' => 'detach', 'task' => 2], 1);
        $this->workflowRequest('checklist', 'POST', ['operation' => 'add', 'tasks' => 'Verify link'], 1);
        $this->workflowRequest('items.complete', 'POST', ['close_unfinished' => 1], 1);
        self::assertStringContainsString('Verify link', $this->renderItems('todo'));
        self::assertSame(0, DB::connection('maint')->table('maint_updates')->count());
    }

    public function testTemplatePreviewAndAuditArePrivate(): void
    {
        MaintenanceDatabase::upgrade();
        $plan = ['name' => 'Fiber work', 'minutes' => 90, 'message' => 'Private splice', 'tasks' => 'Verify',
            'title' => 'Fiber', 'service' => 'Internet', 'area' => 'Downtown', 'body' => 'Short interruption', 'impact' => 'degraded'];
        $this->workflowRequest('templates', 'POST', $plan);
        $list = $this->workflowRequest('templates')->render();
        self::assertStringContainsString('Fiber work', $list);
        self::assertStringContainsString('data-label="Duration"', $list);
        self::assertStringContainsString(route('maint.templates', ['add' => 1]), $list);
        self::assertStringContainsString('title="Add new template" aria-label="Add new template"', $list);
        self::assertStringContainsString('fa fa-plus', $list);
        self::assertStringContainsString(route('maint.templates', ['edit' => 1]), $list);
        self::assertStringContainsString('title="Edit template" aria-label="Edit template"', $list);
        self::assertStringContainsString('fa fa-pencil', $list);
        self::assertStringNotContainsString('Save template', $list);
        $new = $this->workflowRequest('templates', 'GET', ['add' => 1])->render();
        self::assertStringContainsString('New template', $new);
        self::assertStringNotContainsString('Fiber work', $new);
        $edit = $this->workflowRequest('templates', 'GET', ['edit' => 1])->render();
        self::assertStringContainsString('value="Fiber work"', $edit);
        self::assertStringContainsString('Short interruption', $edit);
        self::assertStringContainsString('Cancel', $edit);
        self::assertStringNotContainsString('Use template', $edit);
        $form = $this->workflowRequest('items.notice', 'GET', ['template' => 1])->render();
        foreach (['Private splice', 'value="Fiber"', 'value="Internet"', 'value="Downtown"'] as $text) {
            self::assertStringContainsString($text, $form);
        }
        $this->workflowRequest('items.store', 'POST', ['starts_at' => '2098-01-01T23:30', 'kind' => 'notice', 'title' => 'Fiber', 'message' => 'Private splice', 'template_id' => 1, 'tasks' => 'Verify']);
        self::assertSame('2098-01-02 01:00:00', DB::connection('maint')->table('maint_items')->find(1)->ends_at);
        self::assertStringContainsString('Short interruption', $this->renderItems('notice'));
        foreach (['preview', 'preview-complete'] as $mode) {
            $page = $this->workflowRequest('progress.store', 'POST', self::WINDOW + $plan + ['audience' => $mode, 'status' => 'working'], 1);
            self::assertStringContainsString('Short interruption', $page->getContent());
            self::assertStringNotContainsString('Private splice', $page->getContent());
            self::assertStringNotContainsString('http-equiv="refresh"', $page->getContent());
            self::assertStringNotContainsString('Short interruption', $this->customerPage()->getContent());
        }
        self::assertNull(DB::connection('maint')->table('maint_items')->find(1)->completed_at);
        $this->workflowRequest('templates', 'POST', ['id' => 1, 'minutes' => 30] + $plan);
        $this->workflowRequest('templates', 'POST', ['operation' => 'delete', 'id' => 1, 'confirm' => 1]);
        self::assertStringContainsString('Operator', $this->workflowRequest('audit')->render());
        self::assertStringContainsString('data-label="Details"', $this->workflowRequest('audit')->render());
        self::assertStringContainsString('Short interruption', $this->renderItems('notice'));
    }

    private function planSetup(): void
    {
        MaintenanceDatabase::upgrade();
        DB::table('users')->insert([
            ['user_id' => 11, 'enabled' => 1, 'username' => 'Avery', 'email' => 'avery@example.net'],
            ['user_id' => 12, 'enabled' => 1, 'username' => 'Taylor', 'email' => 'taylor@example.net'],
        ]);
        $this->user->user_id = 11;
    }

    private function saveRules(array $changes): void
    {
        $this->workflowRequest('automation', 'POST', $changes + [
            'subject' => '{company} {event} {title}', 'body' => "{message}\n{url}",
            'start_message' => 'Public start',
        ]);
    }

    public function testPriorityUpgradePreservesExistingTodo(): void
    {
        $this->planSetup();
        $db = DB::connection('maint');
        $name = '2026_12_30_000003_add_todo_priority';
        (require __DIR__ . "/../database/migrations/$name.php")->down();
        $db->table('maint_migrations')->where('migration', $name)->delete();
        $db->table('maint_items')->insert(['kind' => 'todo', 'message' => 'Existing', 'technician_id' => 11,
            'created_at' => now(), 'updated_at' => now()]);
        self::assertSame(MaintenanceDatabase::Pending, MaintenanceDatabase::status());
        self::assertSame(MaintenanceDatabase::Ready, MaintenanceDatabase::upgrade());
        $task = $db->table('maint_items')->sole();
        self::assertSame(2, $task->priority);
        self::assertSame(11, $task->technician_id);
    }

    public function testTodoNoticeAssignmentAndReassignment(): void
    {
        $this->planSetup();
        $db = DB::connection('maint');
        foreach (['Rack swap', 'Fiber repair'] as $message) {
            $this->workflowRequest('items.store', 'POST', ['title' => $message] + self::WINDOW + ['kind' => 'notice', 'message' => $message]);
        }
        $task = ['kind' => 'todo', 'message' => 'Inspect', 'technician_id' => 11, 'priority' => 4];
        $this->workflowRequest('items.store', 'POST', $task + ['parent_id' => '1']);
        $this->workflowRequest('items.store', 'POST', ['kind' => 'todo', 'message' => 'Inventory']);
        $table = $this->renderItems('todo');
        $widget = app(\DRP\Maint\TodoWidget::class)->getView(request())->render();
        self::assertStringContainsString(route('maint.progress.show', 1), $table);
        self::assertStringContainsString('Rack swap', $table);
        self::assertStringNotContainsString('Rack swap', $widget);
        self::assertStringNotContainsString('Inspect', $widget);
        self::assertStringNotContainsString('Fiber repair', $widget);
        self::assertStringContainsString('id="todo-maintenance"', $table);
        self::assertStringContainsString('data-parent="none"', $table);
        $edit = $this->workflowRequest('items.edit', 'GET', [], 3)->render();
        self::assertStringContainsString('value="1" selected>#1', $edit);
        $update = fn ($id) => $this->workflowRequest('items.update', 'PATCH', ['message' => 'Inspect', 'parent_id' => $id], 3);
        $update(2);
        $item = $db->table('maint_items')->find(3);
        self::assertSame(2, $item->parent_id);
        self::assertSame(11, $item->technician_id);
        self::assertSame(4, $item->priority);
        self::assertSame(1, $this->workflowRequest('progress.show', 'GET', [], 2)->getData()['item']->remaining);
        $this->workflowRequest('items.complete', 'POST', ['close_unfinished' => 1], 2);
        $update(2);
        self::assertStringContainsString('Fiber repair (Closed)', $this->workflowRequest('items.edit', 'GET', [], 3)->render());
        $update(null);
        self::assertNull($db->table('maint_items')->find(3)->parent_id);
        foreach ([2, 3, 4, 999] as $invalid) {
            try {
                $update($invalid);
                self::fail('Expected an open notice');
            } catch (\Illuminate\Validation\ValidationException $error) {
                self::assertArrayHasKey('parent_id', $error->errors());
            }
        }
        self::assertNull($db->table('maint_items')->find(3)->parent_id);
    }

    public function testTodoPriorities(): void
    {
        $this->planSetup();
        $db = DB::connection('maint');
        $this->workflowRequest('items.store', 'POST', ['kind' => 'todo', 'message' => 'Inspect rack', 'technician_id' => 11]);
        self::assertSame(2, $db->table('maint_items')->sole()->priority);
        $this->workflowRequest('items.update', 'PATCH', ['message' => 'Inspect rack', 'priority' => 4], 1);
        $this->workflowRequest('items.store', 'POST', ['kind' => 'todo', 'message' => 'Inventory', 'priority' => 1]);
        $this->workflowRequest('items.store', 'POST', ['kind' => 'todo', 'message' => 'Replace battery', 'priority' => 3]);
        $html = $this->renderItems('todo');
        self::assertStringContainsString('data-rank="4"', $html);
        self::assertStringNotContainsString('name="priority"', $html);
        $add = $this->workflowRequest('items.todo', 'GET', ['add' => 1])->render();
        self::assertStringContainsString('name="priority"', $add);
        self::assertStringContainsString('What needs doing?', $add);
        self::assertStringContainsString('Cancel', $add);
        self::assertStringNotContainsString('id="maint-todos"', $add);
        $edit = $this->workflowRequest('items.edit', 'GET', [], 1)->render();
        self::assertStringContainsString('value="4" selected>Urgent', $edit);
        $widget = app(\DRP\Maint\TodoWidget::class)->getView(request())->render();
        self::assertMatchesRegularExpression('/To-Do #1.*To-Do #3.*To-Do #2/s', $widget);
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $this->workflowRequest('items.store', 'POST', ['kind' => 'todo', 'message' => 'Invalid', 'priority' => 5]);
    }

    public function testProviderDialLinksPreserveExtensionsAndEscapeLabels(): void
    {
        $provider = (object) ['phones' => "Support +1 (555) 010-1234 ext. 2\n<script>Call office</script>\n555-0100 / 555-0101"];
        $html = view('maint::provider-phones', compact('provider'))->render();
        self::assertStringContainsString('href="tel:+15550101234;ext=2"', $html);
        self::assertStringContainsString('&lt;script&gt;', $html);
        self::assertSame(1, substr_count($html, 'href='));
    }

    public function testViewPreferencesRespectUserExplicitLinksAndReset(): void
    {
        $session = new \Illuminate\Session\Store('test', new \Illuminate\Session\ArraySessionHandler(10));
        $this->user->user_id = 11;
        $visit = function (array $query, string $page = 'calendar') use ($session) {
            $request = Request::create('/', 'GET', $query);
            $request->setLaravelSession($session);
            $request->setUserResolver(fn () => $this->user);

            return \DRP\Maint\ViewPreferences::filters($request, $page, $request->only('mode', 'date', 'device'));
        };
        $saved = ['mode' => 'week', 'device' => 'edge'];
        $visit($saved + ['remember' => 1, 'date' => '2027-01-01']);
        self::assertSame($saved, $visit([]));
        self::assertSame([], $visit([], 'notices'));
        self::assertSame(['mode' => 'agenda'], $visit(['mode' => 'agenda']));
        self::assertSame([], $visit(['ics' => 1]));
        $this->user->user_id = 12;
        self::assertSame([], $visit([]));
        $this->user->user_id = 11;
        self::assertSame($saved, $visit([]));
        $visit(['clear' => 1]);
        self::assertSame([], $visit([]));
    }

    public function testTodoTitleAndOptionalNote(): void
    {
        $this->planSetup();
        $form = $this->workflowRequest('items.todo', 'GET', ['add' => 1])->render();
        self::assertMatchesRegularExpression('/id="todo-title".*Primary technician.*Note \(optional\)/s', $form);
        $this->workflowRequest('items.store', 'POST', ['kind' => 'todo', 'title' => 'Replace FTP server']);
        $this->workflowRequest('items.update', 'PATCH', ['title' => 'Replace server', 'message' => 'Keep <backup>'], 1);
        $list = $this->renderItems('todo');
        self::assertStringContainsString('Replace server', $list);
        self::assertStringNotContainsString('Keep &lt;backup&gt;', $list);
        self::assertStringContainsString(route('maint.items.todo', ['view' => 1]), $list);
        self::assertStringContainsString('aria-label="View to-do"', $list);
        $view = $this->workflowRequest('items.todo', 'GET', ['view' => 1])->render();
        self::assertStringNotContainsString('<textarea', $view);
        $widget = app(\DRP\Maint\TodoWidget::class)->getView(request())->render();
        self::assertStringContainsString('href="' . route('maint.items.todo', ['view' => 1]) . '">Replace server</a>', $widget);
        self::assertStringNotContainsString('Keep &lt;backup&gt;', $widget);
        self::assertStringNotContainsString(route('maint.items.edit', 1), $widget);
        foreach ([$this->workflowRequest('items.edit', 'GET', [], 1)->render(), $view] as $html) {
            self::assertStringContainsString('Replace server', $html);
            self::assertStringContainsString('Keep &lt;backup&gt;', $html);
        }
        $this->workflowRequest('items.update', 'PATCH', ['title' => 'Replace server', 'message' => null], 1);
        self::assertSame('', DB::connection('maint')->table('maint_items')->where('id', 1)->value('message'));
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $this->workflowRequest('items.store', 'POST', ['kind' => 'todo', 'title' => '', 'message' => null]);
    }

    public function testTodoTableActionsAndFilters(): void
    {
        $this->planSetup();
        $this->workflowRequest('items.store', 'POST', ['kind' => 'todo', 'message' => 'Inspect spare', 'device_id' => 'manual:Bench switch', 'technician_id' => 11]);
        $this->workflowRequest('items.store', 'POST', ['kind' => 'todo', 'message' => 'Arrange pickup']);
        $html = $this->renderItems('todo');
        foreach ([route('maint.items.todo', ['add' => 1]), 'fa fa-plus', 'table-striped', 'todo-search', 'todo-tech', 'id="todo-1"', 'id="todo-2"', 'Bench switch', 'Unassigned'] as $text) {
            self::assertStringContainsString($text, $html);
        }
        foreach (['edit', 'confirm-delete', 'complete'] as $action) {
            self::assertStringContainsString(route('maint.items.' . $action, 1), $html);
        }
        self::assertStringContainsString('data-label="Technician"', $html);
        self::assertStringContainsString('data-priority="4"', $html);
        self::assertStringContainsString('data-sort="Sort by"', $html);
        self::assertStringContainsString('aria-label="My To-Do List"', $html);
        self::assertStringNotContainsString('id="maint-todos"', $this->renderItems('notice'));
        $this->workflowRequest('items.complete', 'POST', [], 1);
        $remaining = $this->renderItems('todo');
        self::assertStringNotContainsString('id="todo-1"', $remaining);
        self::assertStringContainsString('id="todo-2"', $remaining);
    }

    public function testContactsAndManualDevices(): void
    {
        $this->planSetup();
        DB::table('users')->where('user_id', 11)->update(['realname' => 'Avery Jones']);
        $this->workflowRequest('items.contact', 'POST', ['kind' => 'todo', 'name' => 'Pat Smith']);
        $html = $this->workflowRequest('items.todo', 'GET', ['add' => 1])->render();
        self::assertStringNotContainsString('No login', $html);
        self::assertStringContainsString('title="Add tech - no login"', $html);
        $request = Request::create('/', 'POST', ['kind' => 'notice', 'name' => 'Pat Smith']);
        $request->headers->set('Accept', 'application/json');
        $result = (new ItemController($this->plugins))->contact($request)->getData(true);
        self::assertSame('Pat Smith *', $result['label']);
        self::assertSame(\DRP\Maint\Planning::CONTACT_BASE + 1, $result['id']);
        self::assertStringNotContainsString('Avery Jones *', $html);
        foreach (['Avery Jones', 'Taylor', 'Pat Smith *'] as $label) {
            self::assertStringContainsString($label, $html);
        }
        self::assertSame(2, DB::table('users')->count());
        $this->saveRules(['team' => ['assigned']]);
        $db = DB::connection('maint');
        $tech = \DRP\Maint\Planning::CONTACT_BASE + $db->table('maint_contacts')->value('id');
        $this->workflowRequest('items.store', 'POST', ['kind' => 'todo', 'message' => 'Inspect',
            'technician_id' => $tech, 'device_id' => 'manual:Spare <AP>']);
        $row = $db->table('maint_items')->sole();
        self::assertSame($tech, $row->technician_id);
        self::assertNull($row->device_id);
        self::assertSame('Spare <AP>', $row->device_label);
        self::assertSame(0, $db->table('maint_deliveries')->count());
        self::assertStringContainsString('Spare &lt;AP&gt;', $this->workflowRequest('items.todo')->render());
        self::assertStringContainsString('manual:Spare &lt;AP&gt;', $this->workflowRequest('items.edit', 'GET', [], $row->id)->render());
        DB::statement('CREATE TABLE devices (device_id INTEGER PRIMARY KEY, hostname TEXT)');
        DB::table('devices')->insert(['device_id' => 7, 'hostname' => 'test-router']);
        $this->workflowRequest('items.update', 'PATCH', ['message' => 'Inspect', 'device_id' => 7], $row->id);
        self::assertNull($db->table('maint_items')->sole()->device_label);
        $this->workflowRequest('items.update', 'PATCH', ['message' => 'Inspect', 'device_id' => 'manual:123'], $row->id);
        self::assertNull($db->table('maint_items')->sole()->device_id);
        self::assertSame('123', $db->table('maint_items')->sole()->device_label);
    }

    public function testNoticeFiltersCopiesAndStaleChanges(): void
    {
        $this->planSetup();
        $form = ['kind' => 'notice', 'title' => 'Fiber swap', 'message' => 'Private work',
            'starts_at' => '2099-02-01T23:00', 'ends_at' => '2099-02-02T01:00',
            'device_id' => 'manual:Edge box', 'technician_id' => 11, 'supporting' => [12],
            'service' => 'FTP', 'area' => 'West', 'recipients' => 'secret@example.net'];
        $this->workflowRequest('items.store', 'POST', $form + ['tasks' => "Check fiber\nCheck traffic"]);
        $filters = ['search' => 'fiber', 'device' => 'edge', 'technician' => '12', 'status' => 'scheduled',
            'from' => '2099-02-02', 'until' => '2099-02-02', 'publication' => 'internal'];
        $list = fn (array $query) => $this->workflowRequest('items.notice', 'GET', $query)->getData();
        self::assertSame(1, $list($filters)['counts']['unpublished']);
        foreach (['from' => '2099-02-03', 'until' => '2099-01-31', 'status' => 'overdue',
            'search' => 'missing', 'technician' => 'none', 'device' => 'router', 'publication' => 'published'] as $key => $value) {
            self::assertCount(0, $list([$key => $value] + $filters)['matches']);
        }
        $revision = $this->revision(1);
        $this->workflowRequest('progress.store', 'POST', ['audience' => 'public', 'status' => 'scheduled',
            'body' => 'Unique original customer announcement'] + $form, 1);
        self::assertCount(1, $list(['publication' => 'published'])['matches']);
        $copy = $this->workflowRequest('items.notice', 'GET', ['duplicate' => '1'])->render();
        foreach (['Fiber swap', 'Check traffic', 'Edge box', 'Private work'] as $text) {
            self::assertStringContainsString($text, $copy);
        }
        foreach (['secret@example.net', '2099-02', 'Unique original customer announcement'] as $text) {
            self::assertStringNotContainsString($text, $copy);
        }
        self::assertSame(3, DB::connection('maint')->table('maint_items')->count());
        try {
            $this->workflowRequest('items.update', 'PATCH', ['revision' => $revision] + $form, 1);
            self::fail('Stale edit accepted');
        } catch (\Illuminate\Validation\ValidationException $e) {
            self::assertArrayHasKey('revision', $e->errors());
        }
        $this->workflowRequest('items.update', 'PATCH', ['title' => 'New title'] + $form, 1);
        self::assertCount(1, $list(['publication' => 'draft'])['matches']);
    }

    public function testPlanningCalendarAndPersonalAssignments(): void
    {
        $this->planSetup();
        $this->workflowRequest('items.store', 'POST', ['title' => 'Test maintenance'] + self::WINDOW + ['kind' => 'notice', 'message' => 'Test maintenance',
            'technician_id' => 11, 'supporting' => [12], 'tasks' => 'Validate routing']);
        $this->workflowRequest('items.store', 'POST', ['title' => 'Other maintenance'] + self::WINDOW + ['kind' => 'notice', 'message' => 'Other maintenance']);
        $this->workflowRequest('items.update', 'PATCH', ['message' => 'Validate routing', 'technician_id' => 11], 2);
        $html = $this->workflowRequest('items.notice', 'GET', ['mine' => 1])->render();
        self::assertStringContainsString('Taylor', $html);
        self::assertStringNotContainsString('Other maintenance', $html);
        self::assertStringContainsString('Validate routing', $this->workflowRequest('items.todo', 'GET', ['mine' => 1])->render());
        foreach (['month', 'week', 'agenda'] as $mode) {
            $filters = ['date' => '2026-12-28', 'mode' => $mode, 'technician' => 12];
            $html = $this->workflowRequest('calendar', 'GET', $filters)->render();
            self::assertStringContainsString('title="Export private calendar (.ics)" aria-label="Export private calendar (.ics)"', $html);
            self::assertStringContainsString('fa fa-download', $html);
            self::assertSame($mode !== 'agenda', str_contains($html, 'aria-controls="maint-day-2026-12-28"'));
            self::assertSame($mode !== 'agenda', str_contains($html, 'aria-controls="maint-day-2026-12-29"'));
            self::assertStringContainsString('All times in', $html);
            self::assertStringNotContainsString('href="#maint-', $html);
            self::assertSame($mode !== 'agenda', str_contains($html, 'type="button" class="back-to-dates'));
            self::assertStringContainsString('id="maint-calendar-options"', $html);
            self::assertStringNotContainsString('min-width:945px', $html);
            foreach (['Previous' => 'left', 'Next' => 'right'] as $label => $direction) {
                self::assertStringContainsString('title="' . $label . '" aria-label="' . $label . '"', $html);
                self::assertStringContainsString('fa fa-chevron-' . $direction, $html);
            }
            self::assertStringContainsString('Test maintenance', $html);
            self::assertStringNotContainsString('Other maintenance', $html);
        }
        $empty = $this->workflowRequest('calendar', 'GET', ['date' => '2027-01-01'])->render();
        self::assertStringContainsString('No events scheduled.', $empty);
        self::assertStringContainsString('aria-controls="maint-day-2027-01-01"', $empty);
        $ics = $this->workflowRequest('calendar', 'GET', ['ics' => 1] + $filters)->getContent();
        self::assertStringContainsString('DTSTART:20261228T103000Z', $ics);
        self::assertStringNotContainsString('Other maintenance', $ics);
        $page = $this->workflowRequest('automation')->render();
        self::assertStringContainsString('Notification &amp; Automation Settings', $page);
        self::assertStringContainsString('class="recipient"', $page);
        self::assertStringContainsString('Email subject', $page);
    }

    public function testAnonymousCalendarOnlyCountsLatestPublicWindows(): void
    {
        MaintenanceDatabase::upgrade();
        $db = DB::connection('maint');
        $this->allowed = false;
        $get = function (array $query) {
            $request = Request::create(route('maint.public.calendar'), 'GET', $query);
            $this->app->instance('request', $request);

            return $this->app['router']->getRoutes()->match($request)->run();
        };
        $add = function (string $kind = 'notice', $closed = null) use ($db) {
            return $db->table('maint_items')->insertGetId(['kind' => $kind, 'title' => 'PRIVATE title',
                'message' => 'PRIVATE note', 'completed_at' => $closed]);
        };
        $publish = function ($id, $start, $end, $public = true) use ($db) {
            $db->table('maint_updates')->insert(['item_id' => $id, 'status' => 'scheduled',
                'title' => 'Fiber <east>', 'body' => $public ? 'Public work' : 'PRIVATE draft',
                'starts_at' => $start, 'ends_at' => $end, 'created_at' => now(), 'published' => $public]);
        };
        $id = $add();
        $publish($id, '2027-01-12 10:00:00', '2027-01-12 12:00:00');
        $start = '2027-01-31 22:00:00';
        $end = '2027-02-02 00:00:00';
        $publish($id, $start, $end);
        $publish($id, $start, $end, false);
        $publish($add(), $start, $end, false);
        $publish($add('todo'), $start, $end);
        $publish($add('notice', now()->subDays(8)), $start, $end);
        $publish($add('notice', now()), '2027-01-31 20:00:00', '2027-02-01 00:00:00');
        $month = $get(['month' => '2027-01']);
        self::assertSame(200, $month->status());
        self::assertStringContainsString('no-store', $month->headers->get('Cache-Control'));
        self::assertStringContainsString('January 31, 2027 · 2 events', $month->getContent());
        self::assertStringContainsString('January 12, 2027 · 0 events', $month->getContent());
        self::assertStringContainsString(route('maint.public.calendar', ['day' => '2027-01-31']), $month->getContent());
        self::assertStringNotContainsString('Fiber', $month->getContent());
        self::assertStringNotContainsString('Public work', $month->getContent());
        $february = $get(['month' => '2027-02'])->getContent();
        self::assertStringContainsString('February 1, 2027 · 1 event', $february);
        self::assertStringContainsString('February 2, 2027 · 0 events', $february);
        $day = $get(['day' => '2027-02-01'])->getContent();
        self::assertStringContainsString('Fiber &lt;east&gt;', $day);
        self::assertStringContainsString('Public work', $day);
        self::assertStringNotContainsString('PRIVATE', $month->getContent() . $day);
        self::assertSame(1, substr_count($day, '<article>'));
        self::assertStringContainsString('No events scheduled.', $get(['day' => '2027-02-02'])->getContent());
        $db->table('maint_updates')->where('item_id', $id)->update(['published' => false]);
        self::assertStringContainsString('No events scheduled.', $get(['day' => '2027-02-01'])->getContent());
        self::assertSame(404, $get(['day' => '2027-02-29'])->status());
        self::assertSame(404, $get(['month' => ['invalid']])->status());
        self::assertSame(200, $get([])->status());
    }

    public function testPublicLinksAndCalendarRespectWithdrawal(): void
    {
        $this->planSetup();
        $this->workflowRequest('items.store', 'POST', ['title' => "Fiber, work", 'area' => 'West county'] + self::WINDOW + ['kind' => 'notice', 'message' => 'PRIVATE', 'technician_id' => 11]);
        self::assertSame(404, $this->workflowRequest('event', 'GET', [], 1)->status());
        $this->workflowRequest('progress.store', 'POST', self::WINDOW + [
            'audience' => 'public', 'status' => 'working', 'area' => 'West county', 'restoration_at' => '2026-12-28T11:00',
            'title' => "Fiber, work\nATTENDEE:bad", 'body' => 'Service update',
        ], 1);
        $html = $this->workflowRequest('event', 'GET', [], 1)->getContent();
        foreach (['West county', 'Estimated restoration', 'Copy link', 'data-start'] as $text) {
            self::assertStringContainsString($text, $html);
        }
        $ics = $this->workflowRequest('ics', 'GET', [], 1)->getContent();
        self::assertStringContainsString('BEGIN:VEVENT', $ics);
        self::assertStringNotContainsString("\nATTENDEE:", $ics);
        $json = $this->workflowRequest('feed')->getContent();
        foreach (['Avery','PRIVATE','technician_id'] as $text) {
            self::assertStringNotContainsString($text, $html . $ics . $json);
        }
        $this->workflowRequest('progress.withdraw', 'POST', [], 1);
        self::assertSame(404, $this->workflowRequest('ics', 'GET', [], 1)->status());
        self::assertSame(404, $this->workflowRequest('event', 'GET', [], 1)->status());
    }

    public function testDeviceMaintenanceTabAndPortPermissions(): void
    {
        $this->nativeFixture();
        DB::statement('CREATE TABLE ports (port_id INTEGER PRIMARY KEY, device_id INTEGER, ifName TEXT, ifDescr TEXT, ifAlias TEXT, deleted INTEGER)');
        foreach ([31 => 17, 32 => 18, 33 => 17, 34 => 17] as $id => $device) {
            DB::table('ports')->insert(['port_id' => $id, 'device_id' => $device, 'ifName' => "eth$id", 'deleted' => (int) ($id === 33)]);
        }
        $choices = $this->workflowRequest('ports', 'GET', ['device' => 17])->getData(true);
        self::assertSame([31, 34], array_column($choices, 'id'));
        $this->workflowRequest('circuit-providers', 'POST', ['action' => 'save', 'name' => 'Metro', 'phones' => 'NOC 555-0111']);
        $base = ['action' => 'save', 'provider_id' => 1, 'device_id' => 17, 'reference' => 'WAN-1',
            'account_number' => '00035', 'service_address' => '23 Lake Street', 'provider_ticket' => 'INC-54',
            'contract_expires' => '2028-09-01', 'circuit_type' => 'Fiber', 'circuit_role' => 'Backup'];
        foreach ([32, 33, 999] as $invalid) {
            try {
                $this->workflowRequest('circuits', 'POST', ['port_id' => $invalid] + $base);
                self::fail('Accepted an unavailable port');
            } catch (\Illuminate\Validation\ValidationException $e) {
                self::assertArrayHasKey('port_id', $e->errors());
            }
        }
        $this->workflowRequest('circuits', 'POST', ['port_id' => 31] + $base);
        $this->workflowRequest('power-providers', 'POST', ['action' => 'save', 'name' => 'Grid Power']);
        $this->workflowRequest('power', 'POST', ['reference' => 'M-123'] + $base);
        $this->workflowRequest('items.store', 'POST', ['kind' => 'todo', 'title' => 'Test failover', 'message' => 'Check', 'device_id' => 17]);
        $tab = \App\View\Components\Device\PageTabs::getTab('maintenance');
        $device = \App\Models\Device::find(17);
        self::assertTrue($tab->visible($device));
        $body = view('maint::device-maintenance', $tab->data($device, request()) + compact('device'))->render();
        foreach (['Router upgrade', 'Test failover', 'WAN-1', 'M-123', 'eth31', 'Grid Power', 'NOC 555-0111'] as $needle) {
            self::assertStringContainsString($needle, $body);
        }
        foreach (['notice', 'todo'] as $kind) {
            $form = $this->workflowRequest('items.' . $kind, 'GET', ['add' => 1, 'device' => 17])->render();
            self::assertStringContainsString('value="17" selected>edge', $form);
        }
        foreach (['circuits', 'power'] as $route) {
            $detail = $this->workflowRequest($route, 'GET', ['view' => 1])->render();
            $export = $this->workflowRequest('resources.export', 'GET', [$route === 'power' ? 'meter' : 'circuit' => 'all'])->getContent();
            foreach (['00035', '23 Lake Street', 'INC-54', '2028-09-01'] as $text) {
                self::assertStringContainsString($text, $detail);
                self::assertStringContainsString($text, $export);
            }
        }
        self::assertStringContainsString('eth31', $this->workflowRequest('circuits', 'GET', ['edit' => 1])->render());
        self::assertStringContainsString('eth31', $this->workflowRequest('resources.export')->getContent());
        self::assertStringNotContainsString('INC-54', $this->workflowRequest('feed')->getContent());
        $this->restrictedDevice = 17;
        self::assertFalse($tab->visible($device));
        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        $tab->data($device, request());
    }

    public function testPowerLocationFiltersAndProviderExport(): void
    {
        $this->nativeFixture();
        $this->workflowRequest('power-providers', 'POST', ['action' => 'save', 'name' => 'Local Utility',
            'phones' => "Outages - 555-0100\nBilling - 555-0101", 'notes' => 'Private utility notes']);
        $base = ['action' => 'save', 'provider_id' => 1];
        $this->workflowRequest('power', 'POST', $base + ['reference' => 'Site meter', 'location_id' => 3]);
        $this->workflowRequest('power', 'POST', $base + ['reference' => 'Device meter', 'device_id' => 17]);
        $this->workflowRequest('power', 'POST', $base + ['reference' => 'Dual meter', 'device_id' => 18, 'location_id' => 3]);

        $list = $this->workflowRequest('power', 'GET', ['location' => 3, 'sort' => 'location'])->render();
        self::assertStringContainsString('aria-sort="ascending"', $list);
        self::assertStringContainsString('direction=desc', $list);
        self::assertStringContainsString('Main office', $list);
        self::assertStringContainsString('Site meter', $list);
        self::assertStringContainsString('Dual meter', $list);
        self::assertStringNotContainsString('Device meter', $list);

        $device = \App\Models\Device::find(18);
        $tab = app(\DRP\Maint\DeviceMaintenance::class);
        $data = $tab->data($device, request());
        self::assertSame(['Dual meter', 'Site meter'], $data['resources']['power']['records']->pluck('reference')->all());

        self::assertStringContainsString('Main office', $this->workflowRequest('power', 'GET', ['view' => 1])->render());
        self::assertStringContainsString('Main office', $this->workflowRequest('resources.export', 'GET', ['meter' => 'all'])->getContent());
        self::assertStringContainsString('power_providers=all', $this->workflowRequest('power-providers')->render());
        $report = $this->workflowRequest('resources.export', 'GET', ['power_providers' => 'all']);
        self::assertStringContainsString('attachment;', $report->headers->get('Content-Disposition'));
        self::assertStringContainsString('no-store', $report->headers->get('Cache-Control'));
        foreach (['Local Utility', 'Billing - 555-0101', 'Private utility notes'] as $text) {
            self::assertStringContainsString($text, $report->getContent());
        }
        self::assertStringNotContainsString('Site meter', $report->getContent());
    }

    public function testDirectorySortPaginationAndPrimaryPhone(): void
    {
        $this->nativeFixture();
        $this->workflowRequest('power-providers', 'POST', ['action' => 'save', 'name' => 'Power Co',
            'phone_rows' => [['label' => 'Billing', 'number' => '555-0101'], ['label' => 'Outage', 'number' => '555-0112']],
            'primary_phone' => '1']);
        for ($i = 1; $i <= 26; $i++) {
            DB::connection('maint')->table('maint_power_meters')->insert(['provider_id' => 1, 'reference' => 'M-' . $i]);
        }
        $view = $this->workflowRequest('power', 'GET', ['sort' => 'reference', 'direction' => 'desc']);
        self::assertSame('M-26', $view->getData()['rows']->first()->reference);
        self::assertCount(25, $view->getData()['rows']);
        self::assertStringContainsString('page=2', $view->render());
        self::assertStringContainsString('Outage - 555-0112', $view->render());
        self::assertStringNotContainsString('Billing - 555-0101', $view->render());
        self::assertCount(1, $this->workflowRequest('power', 'GET', ['page' => 2])->getData()['rows']);
    }

    public function testProviderPhoneRows(): void
    {
        $this->nativeFixture();
        foreach (['power-providers', 'circuit-providers'] as $route) {
            $save = ['action' => 'save', 'name' => 'Example'];
            $this->workflowRequest($route, 'POST', $save + ['phones' => "NOC - 800-672-0181\nBilling 555-0101"]);
            $edit = fn () => $this->workflowRequest($route, 'GET', ['edit' => 1]);
            $form = $edit()->render();
            foreach (['value="NOC"', 'value="800-672-0181"', 'value="Billing"', 'value="555-0101"', 'Add phone'] as $text) {
                self::assertStringContainsString($text, $form);
            }
            $update = fn ($rows) => $this->workflowRequest($route, 'POST', $save + [
                'id' => 1, 'revision' => \DRP\Maint\Workflow::revision($edit()->getData()['row']), 'phone_rows' => $rows,
            ]);
            $billing = ['label' => 'Billing', 'number' => '555-0101'];
            $update([['label' => 'NOC', 'number' => '800-672-0181'], 2 => $billing]);
            $list = $this->workflowRequest($route)->render();
            self::assertStringContainsString('NOC - 800-672-0181', $list);
            self::assertStringNotContainsString('555-0101', $list);
            self::assertStringContainsString('Billing - 555-0101', $this->workflowRequest($route, 'GET', ['view' => 1])->render());
            $update([2 => $billing]);
            self::assertStringContainsString('Billing - 555-0101', $this->workflowRequest($route)->render());
            $update([['label' => '', 'number' => '']]);
            self::assertEmpty($edit()->getData()['row']->phones);
        }
    }

    public function testProviderDirectoryAndCircuitAssignments(): void
    {
        $this->nativeFixture();
        $db = DB::connection('maint');
        $revision = fn ($table) => \DRP\Maint\Workflow::revision($db->table('maint_' . $table)->find(1));
        $provider = ['action' => 'save', 'name' => 'Transit Co', 'website' => 'https://example.net/support',
            'phones' => "NOC 555-0100\nBilling 555-0101", 'notes' => '<private>'];
        self::assertStringContainsString('Provider name', $this->workflowRequest('circuit-providers', 'GET', ['add' => 1])->render());
        $this->workflowRequest('circuit-providers', 'POST', $provider);
        $this->workflowRequest('circuit-providers', 'POST', ['id' => 1, 'revision' => $revision('circuit_providers'), 'name' => 'Transit Inc'] + $provider);
        $list = $this->workflowRequest('circuit-providers')->render();
        self::assertStringNotContainsString('Billing 555-0101', $list);
        foreach (['Transit Inc', 'NOC 555-0100'] as $text) {
            self::assertStringContainsString($text, $list);
        }
        $form = $this->workflowRequest('circuits', 'GET', ['add' => 1, 'provider' => 1, 'device' => 17])->render();
        self::assertStringContainsString('edge', $form);
        $circuit = ['action' => 'save', 'reference' => 'WAN-01', 'provider_id' => 1, 'device_id' => 17, 'notes' => 'Blue handoff'];
        $this->workflowRequest('circuits', 'POST', $circuit);
        $this->workflowRequest('circuits', 'POST', ['reference' => 'WAN-02'] + $circuit);
        $html = $this->workflowRequest('circuits', 'GET', ['device' => 17, 'provider' => 1])->render();
        foreach (['WAN-01', 'WAN-02', 'NOC 555-0100', 'edge'] as $text) {
            self::assertStringContainsString($text, $html);
        }
        self::assertCount(1, $this->workflowRequest('circuits', 'GET', ['search' => 'wan-02'])->getData()['rows']);
        $editor = $this->workflowRequest('circuits', 'GET', ['edit' => 1])->render();
        foreach (['Blue handoff', 'https://example.net/support', '&lt;private&gt;'] as $detail) {
            self::assertStringNotContainsString($detail, $html);
            self::assertStringNotContainsString($detail, $list);
            self::assertStringContainsString($detail, $editor);
        }
        self::assertStringContainsString('Delete circuit', $editor);
        self::assertStringContainsString('Circuit notes', $editor);
        $edit = ['id' => 1, 'revision' => $revision('circuits'), 'device_id' => 18] + $circuit;
        $this->workflowRequest('circuits', 'POST', $edit);
        self::assertSame(18, $db->table('maint_circuits')->find(1)->device_id);
        $delete = ['action' => 'delete', 'id' => 1, 'confirm' => 1];
        foreach ([
            ['circuit-providers', ['website' => 'javascript:alert(1)'] + $provider, 'website'],
            ['circuit-providers', $delete + ['revision' => $revision('circuit_providers')], 'provider_id'],
            ['circuits', $edit, 'revision'],
            ['circuits', $circuit, 'reference'],
            ['circuits', ['device_id' => 99] + $circuit, 'device_id'],
            ['circuits', ['provider_id' => 99] + $circuit, 'provider_id'],
        ] as [$route, $fields, $key]) {
            try {
                $this->workflowRequest($route, 'POST', $fields);
                self::fail('Expected rejection for ' . $key);
            } catch (\Illuminate\Validation\ValidationException $e) {
                self::assertArrayHasKey($key, $e->errors());
            }
        }
        $this->workflowRequest('circuits', 'POST', ['revision' => $revision('circuits'), 'device_id' => null] + $edit);
        self::assertNull($db->table('maint_circuits')->find(1)->device_id);
        $this->workflowRequest('circuits', 'POST', $delete + ['revision' => $revision('circuits')]);
        $this->workflowRequest('circuits', 'POST', ['id' => 2, 'revision' => \DRP\Maint\Workflow::revision($db->table('maint_circuits')->find(2))] + $delete);
        $this->workflowRequest('circuit-providers', 'POST', $delete + ['revision' => $revision('circuit_providers')]);
        self::assertSame(0, $db->table('maint_circuit_providers')->count());
    }

    public function testPowerAndCircuitDirectoriesAreSeparate(): void
    {
        $this->nativeFixture();
        $db = DB::connection('maint');
        $this->workflowRequest('circuit-providers', 'POST', ['action' => 'save', 'name' => 'Fiber Co']);
        $this->workflowRequest('power-providers', 'POST', [
            'action' => 'save', 'name' => 'Electric Co', 'phones' => "Outage 555-0123\nOffice 555-0145",
            'website' => 'https://power.example/outages', 'notes' => 'Account support',
        ]);
        $data = ['action' => 'save', 'reference' => '00123', 'provider_id' => 1, 'device_id' => 17];
        $this->workflowRequest('circuits', 'POST', $data);
        $this->workflowRequest('power', 'POST', $data + ['notes' => 'Panel B']);
        $power = $this->workflowRequest('power', 'GET', ['device' => 17])->render();
        foreach (['Meter ID', '00123', 'Electric Co', 'Outage 555-0123', 'edge',
            '/maint/power/providers'] as $text) {
            self::assertStringContainsString($text, $power);
        }
        self::assertStringContainsString('href="tel:5550123">Outage 555-0123</a>', $power);
        self::assertStringNotContainsString('Office 555-0145', $power);
        self::assertStringContainsString('data-label="Meter ID"', $power);
        self::assertStringContainsString('data-label="Primary phone"', $power);
        self::assertStringNotContainsString('Fiber Co', $power);
        $circuits = $this->workflowRequest('circuits')->render();
        self::assertStringContainsString('/maint/circuits/providers', $circuits);
        self::assertStringNotContainsString('Electric Co', $circuits);
        $menu = explode('</nav>', $circuits)[0];
        self::assertStringNotContainsString('/providers', $menu);
        self::assertStringContainsString('/maint/power', $menu);
        $editor = $this->workflowRequest('power', 'GET', ['edit' => 1])->render();
        self::assertStringContainsString('Edit power meter', $editor);
        self::assertStringContainsString('Meter notes', $editor);
        self::assertStringContainsString('Provider notes', $editor);
        foreach (['https://power.example/outages', 'Panel B', 'Account support'] as $detail) {
            self::assertStringNotContainsString($detail, $power);
            self::assertStringNotContainsString($detail, $this->workflowRequest('power-providers')->render());
            self::assertStringContainsString($detail, $editor);
        }
        self::assertStringContainsString('Add power provider', $this->workflowRequest('power-providers', 'GET', ['add' => 1])->render());
        self::assertStringContainsString('Add power meter', $this->workflowRequest('power-providers')->render());
        $meter = $db->table('maint_power_meters')->find(1);
        $this->workflowRequest('power', 'POST', ['id' => 1, 'device_id' => 18, 'notes' => 'Panel A',
            'revision' => \DRP\Maint\Workflow::revision($meter)] + $data);
        self::assertSame('Panel A', $db->table('maint_power_meters')->find(1)->notes);
        self::assertSame('Account support', $db->table('maint_power_providers')->find(1)->notes);
        self::assertSame(18, $db->table('maint_power_meters')->find(1)->device_id);
        self::assertSame(17, $db->table('maint_circuits')->find(1)->device_id);
        self::assertStringNotContainsString('Electric Co', $this->workflowRequest('feed')->getContent());
    }

    public function testReadOnlyDirectoryDetails(): void
    {
        $this->nativeFixture();
        foreach (['circuits' => 'circuit-providers', 'power' => 'power-providers'] as $route => $providers) {
            $this->workflowRequest($providers, 'POST', ['action' => 'save', 'name' => 'Utility',
                'phones' => 'NOC 555-1111', 'website' => 'https://example.org/help', 'notes' => 'Provider <notes>']);
            $this->workflowRequest($route, 'POST', ['action' => 'save', 'reference' => 'ID-123', 'provider_id' => 1,
                'device_id' => 17, 'notes' => 'Local <notes>']);
            foreach ([$providers, $route] as $page) {
                $list = $this->workflowRequest($page)->render();
                self::assertStringContainsString('fa-eye', $list);
                $html = $this->workflowRequest($page, 'GET', ['view' => 1, 'search' => 'Utility'])->render();
                foreach (['Utility', 'NOC 555-1111', 'https://example.org/help', 'Provider &lt;notes&gt;', 'search=Utility'] as $text) {
                    self::assertStringContainsString($text, $html);
                }
                self::assertStringNotContainsString('<form', $html);
                self::assertStringNotContainsString('<textarea', $html);
                if ($page === $route) {
                    foreach (['edge', 'ID-123', 'Local &lt;notes&gt;', $route === 'power' ? 'Meter notes' : 'Circuit notes'] as $text) {
                        self::assertStringContainsString($text, $html);
                    }
                }
            }
            $this->restrictedDevice = 17;
            try {
                $this->workflowRequest($route, 'GET', ['view' => 1]);
                self::fail('Viewed restricted assignment');
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                self::assertSame(403, $e->getStatusCode());
            }
            $this->restrictedDevice = null;
        }
    }

    public function testEmergencyResourceDownload(): void
    {
        $this->nativeFixture();
        self::assertStringContainsString('Emergency export', $this->renderPage());
        foreach (['circuits' => 'circuit-providers', 'power' => 'power-providers'] as $route => $directory) {
            $this->workflowRequest($directory, 'POST', ['action' => 'save', 'name' => 'Support '.$route,
                'phones' => "Emergency 555-0145\nBilling 555-0146", 'website' => 'https://example.net/help',
                'notes' => 'Provider <script>alert(1)</script>']);
            $this->workflowRequest($directory, 'POST', ['action' => 'save', 'name' => 'Spare '.$route]);
            foreach ([17 => 'Visible', 18 => 'Restricted', 0 => 'Unassigned'] as $id => $label) {
                $this->workflowRequest($route, 'POST', ['action' => 'save', 'reference' => "$label-$route-001",
                    'provider_id' => 1, 'device_id' => $id ?: null, 'notes' => "$label notes"]);
            }
        }
        $this->restrictedDevice = 18;
        $file = $this->workflowRequest('resources.export');
        self::assertMatchesRegularExpression('/^attachment; filename="maintenance-resources-.*\.html"$/', $file->headers->get('Content-Disposition'));
        self::assertStringContainsString('no-store', $file->headers->get('Cache-Control'));
        $html = $file->getContent();
        foreach (['Visible-circuits-001', 'Visible-power-001', 'Spare power', 'Spare circuits', 'edge',
            'Unassigned-power-001', 'Emergency 555-0145', 'Billing 555-0146', 'https://example.net/help',
            '&lt;script&gt;', 'Visible notes', '@media print', 'Private copy'] as $text) {
            self::assertStringContainsString($text, $html);
        }
        foreach (['Restricted', '<script', '<link', '<img', 'src=', '<form', 'href="http'] as $text) {
            self::assertStringNotContainsString($text, $html);
        }
        $this->allowed = false;
        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        $this->workflowRequest('resources.export');
    }

    public function testCircuitNetworkDetails(): void
    {
        $this->nativeFixture();
        $this->workflowRequest('circuit-providers', 'POST', ['action' => 'save', 'name' => 'Carrier', 'asn' => '4200000001']);
        $base = ['action' => 'save', 'provider_id' => 1];
        $this->workflowRequest('circuits', 'POST', $base + ['reference' => 'West', 'interface_ip' => '192.0.2.2/30', 'gateway' => '192.0.2.1']);
        $this->workflowRequest('circuits', 'POST', $base + ['reference' => 'East', 'interface_ip' => '2001:db8::2/64', 'gateway' => '2001:db8::1']);
        $view = $this->workflowRequest('circuits', 'GET', ['view' => 1])->render();
        $edit = $this->workflowRequest('circuits', 'GET', ['edit' => 1])->render();
        $export = $this->workflowRequest('resources.export')->getContent();
        foreach (['AS4200000001', '192.0.2.2/30', '192.0.2.1'] as $value) {
            self::assertStringContainsString($value, $view);
            self::assertStringContainsString($value, $edit);
            self::assertStringContainsString($value, $export);
            self::assertStringNotContainsString($value, $this->workflowRequest('feed')->getContent());
        }
        self::assertStringContainsString('2001:db8::2/64', $export);
        self::assertStringNotContainsString('2001:db8::2/64', $view);
        self::assertStringContainsString('AS4200000001', $this->workflowRequest('circuit-providers', 'GET', ['view' => 1])->render());
        self::assertStringContainsString('value="4200000001"', $this->workflowRequest('circuit-providers', 'GET', ['edit' => 1])->render());
        self::assertStringNotContainsString('name="asn"', $this->workflowRequest('power-providers', 'GET', ['add' => 1])->render());
        self::assertCount(2, $this->workflowRequest('circuits', 'GET', ['search' => 'AS4200000001'])->getData()['rows']);
        self::assertCount(1, $this->workflowRequest('circuits', 'GET', ['search' => '192.0.2.1'])->getData()['rows']);
        foreach (['asn' => '4294967296', 'gateway' => 'invalid', 'interface_ip' => '192.0.2.2/33'] as $key => $value) {
            try {
                $this->workflowRequest($key === 'asn' ? 'circuit-providers' : 'circuits', 'POST',
                    $base + ['name' => 'Invalid', 'reference' => 'Invalid', $key => $value]);
                self::fail("Invalid $key accepted");
            } catch (\Illuminate\Validation\ValidationException $error) {
                self::assertArrayHasKey($key, $error->errors());
            }
        }
    }

    public function testCircuitSpeedsAndSalesContact(): void
    {
        $this->nativeFixture();
        $provider = ['action' => 'save', 'name' => 'Carrier', 'sales_name' => 'Casey <Sales>',
            'sales_phone' => '555-0145 ext. 3', 'sales_email' => 'sales@example.org'];
        $this->workflowRequest('circuit-providers', 'POST', $provider);
        $base = ['action' => 'save', 'provider_id' => 1];
        $this->workflowRequest('circuits', 'POST', $base + ['reference' => 'West', 'link_speed_mbps' => 10000, 'purchased_mbps' => 500]);
        $this->workflowRequest('circuits', 'POST', $base + ['reference' => 'East', 'link_speed_mbps' => 400000, 'purchased_mbps' => 2500]);
        $view = $this->workflowRequest('circuits', 'GET', ['view' => 1])->render();
        $other = $this->workflowRequest('circuits', 'GET', ['view' => 2])->render();
        $edit = $this->workflowRequest('circuits', 'GET', ['edit' => 1])->render();
        $export = $this->workflowRequest('resources.export')->getContent();
        $contact = $this->workflowRequest('circuit-providers', 'GET', ['view' => 1])->render();
        foreach ([$view, $other, $edit, $export, $contact] as $html) {
            self::assertStringContainsString('Casey &lt;Sales&gt;', $html);
            self::assertStringContainsString('mailto:sales@example.org', $html);
            self::assertStringContainsString('tel:5550145;ext=3', $html);
        }
        foreach ([$view, $export] as $html) {
            self::assertStringContainsString('10 Gbps', $html);
            self::assertStringContainsString('500 Mbps', $html);
        }
        self::assertStringContainsString('400 Gbps', $other);
        self::assertStringContainsString('2.5 Gbps', $other);
        self::assertStringContainsString('value="10000" selected>10 Gbps', $edit);
        self::assertStringContainsString('value="500" selected>500 Mbps', $edit);
        self::assertSame(2, substr_count($edit, 'Custom (Mbps)'));
        $this->workflowRequest('circuits', 'POST', $base + ['reference' => 'Custom', 'link_speed_mbps' => 1250, 'purchased_mbps' => 375]);
        $custom = $this->workflowRequest('circuits', 'GET', ['edit' => 3])->render();
        self::assertSame(2, substr_count($custom, 'value="custom" selected'));
        self::assertStringContainsString('value="1250" required', $custom);
        self::assertStringContainsString('value="375" required', $custom);
        self::assertStringNotContainsString('sales@example.org', $this->workflowRequest('feed')->getContent());
        self::assertStringContainsString('sales_email', $this->workflowRequest('power-providers', 'GET', ['add' => 1])->render());
        self::assertCount(3, $this->workflowRequest('circuits', 'GET', ['search' => 'Casey'])->getData()['rows']);
        foreach (['link_speed_mbps' => 99, 'purchased_mbps' => 400001, 'sales_email' => 'invalid'] as $key => $value) {
            try {
                $this->workflowRequest($key === 'sales_email' ? 'circuit-providers' : 'circuits', 'POST',
                    $base + ['reference' => 'Invalid', 'name' => 'Invalid', $key => $value]);
                self::fail("Invalid $key accepted");
            } catch (\Illuminate\Validation\ValidationException $error) {
                self::assertArrayHasKey($key, $error->errors());
            }
        }
    }

    public function testResourceRowPdfDownloadsOnlyOneVisibleAssignment(): void
    {
        $this->nativeFixture();
        foreach (['circuit' => 'circuits', 'meter' => 'power'] as $key => $route) {
            $providers = $key === 'meter' ? 'power-providers' : 'circuit-providers';
            $this->workflowRequest($providers, 'POST', ['action' => 'save', 'name' => 'Sample Service']);
            foreach ([17, 18] as $device) {
                $this->workflowRequest($route, 'POST', ['action' => 'save', 'provider_id' => 1,
                    'reference' => 'Example ' . $device, 'device_id' => $device]);
            }
            $this->restrictedDevice = 18;
            $list = $this->workflowRequest($route)->render();
            self::assertStringContainsString($key . '=1&amp;format=pdf', $list);
            self::assertStringNotContainsString($key . '=2&amp;format=pdf', $list);
            $pdf = $this->workflowRequest('resources.export', 'GET', [$key => '1', 'format' => 'pdf']);
            self::assertSame('application/pdf', $pdf->headers->get('Content-Type'));
            self::assertStringContainsString('.pdf"', $pdf->headers->get('Content-Disposition'));
            self::assertStringContainsString('no-store', $pdf->headers->get('Cache-Control'));
            self::assertStringStartsWith('%PDF-', $pdf->getContent());
            foreach (['2', 'all'] as $denied) {
                try {
                    $this->workflowRequest('resources.export', 'GET', [$key => $denied, 'format' => 'pdf']);
                    self::fail('PDF request must be for one visible record');
                } catch (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException) {
                    $this->addToAssertionCount(1);
                }
            }
            $this->restrictedDevice = null;
        }
    }

    public function testPrivateCircuitReportsRespectScopeAndVisibility(): void
    {
        $this->nativeFixture();
        $this->workflowRequest('circuit-providers', 'POST', ['action' => 'save', 'name' => 'Fiber Co', 'asn' => 64512,
            'phones' => 'Support 555-0123', 'website' => 'https://example.org/help', 'notes' => 'Account <private>',
            'sales_name' => 'Jane', 'sales_phone' => '555-0111', 'sales_email' => 'sales@example.org']);
        foreach ([17 => 'West', 18 => 'Restricted', 0 => 'Unassigned circuit'] as $device => $ref) {
            $this->workflowRequest('circuits', 'POST', ['action' => 'save', 'reference' => $ref, 'device_id' => $device ?: null,
                'provider_id' => 1, 'link_speed_mbps' => 10000, 'purchased_mbps' => 500, 'interface_ip' => '192.0.2.2/30',
                'gateway' => '192.0.2.1', 'notes' => 'Rack <script>']);
        }
        $this->restrictedDevice = 18;
        $download = fn ($scope) => $this->workflowRequest('resources.export', 'GET', ['circuit' => $scope]);
        $file = $download('1');
        self::assertStringContainsString('attachment;', $file->headers->get('Content-Disposition'));
        self::assertStringContainsString('no-store', $file->headers->get('Cache-Control'));
        $single = $file->getContent();
        $all = $download('all')->getContent();
        self::assertStringNotContainsString('Unassigned circuit', $single);
        self::assertStringContainsString('Unassigned circuit', $all);
        foreach ([$single, $all] as $html) {
            foreach (['West', 'edge', 'Fiber Co', 'AS64512', '10 Gbps', '500 Mbps', '192.0.2.2/30', '192.0.2.1',
                'Jane', '555-0111', 'sales@example.org', '555-0123', 'https://example.org/help', 'Account &lt;private&gt;',
                'Rack &lt;script&gt;', '@media print', 'Private copy'] as $text) {
                self::assertStringContainsString($text, $html);
            }
            self::assertStringNotContainsString('Restricted', $html);
            self::assertStringNotContainsString('<script', $html);
        }
        $this->expectException(\Symfony\Component\HttpKernel\Exception\NotFoundHttpException::class);
        $download('2');
    }

    public function testPrivateMeterReportsRespectScopeAndVisibility(): void
    {
        $this->nativeFixture();
        $this->workflowRequest('power-providers', 'POST', ['action' => 'save', 'name' => 'Electric Co',
            'phones' => 'Support 555-0123', 'website' => 'https://example.org/help', 'notes' => 'Account <private>',
            'sales_name' => 'Jane', 'sales_phone' => '555-0111', 'sales_email' => 'sales@example.org']);
        foreach ([17 => 'West', 18 => 'Restricted', 0 => 'Spare meter'] as $device => $ref) {
            $this->workflowRequest('power', 'POST', ['action' => 'save', 'reference' => $ref, 'device_id' => $device ?: null,
                'provider_id' => 1, 'notes' => 'Rack <script>']);
        }
        $this->restrictedDevice = 18;
        $download = fn ($scope) => $this->workflowRequest('resources.export', 'GET', ['meter' => $scope]);
        self::assertStringContainsString('meter=all', $this->workflowRequest('power', 'GET')->render());
        self::assertStringContainsString('meter=1', $this->workflowRequest('power', 'GET', ['view' => 1])->render());
        self::assertStringContainsString('sales@example.org', $this->workflowRequest('power', 'GET', ['edit' => 1])->render());
        self::assertStringContainsString('sales@example.org', $this->workflowRequest('resources.export', 'GET')->getContent());
        $file = $download('1');
        self::assertStringContainsString('attachment;', $file->headers->get('Content-Disposition'));
        self::assertStringContainsString('no-store', $file->headers->get('Cache-Control'));
        $single = $file->getContent();
        $all = $download('all')->getContent();
        self::assertStringNotContainsString('Spare meter', $single);
        self::assertStringContainsString('Spare meter', $all);
        foreach ([$single, $all] as $html) {
            foreach (['West', 'edge', 'Electric Co', 'Jane', '555-0111', 'sales@example.org', '555-0123', 'https://example.org/help', 'Account &lt;private&gt;',
                'Rack &lt;script&gt;', '@media print', 'Private copy'] as $text) {
                self::assertStringContainsString($text, $html);
            }
            self::assertStringContainsString('Meter notes', $html);
            self::assertStringNotContainsString('Gateway', $html);
            self::assertStringNotContainsString('Restricted', $html);
            self::assertStringNotContainsString('<script', $html);
        }
        $this->expectException(\Symfony\Component\HttpKernel\Exception\NotFoundHttpException::class);
        $download('2');
    }

    public function testPowerUpgradeRetainsCircuitLinks(): void
    {
        MaintenanceDatabase::upgrade();
        $db = DB::connection('maint');
        $locations = '2027_01_02_000002_add_power_locations';
        (require MaintenanceDatabase::PATH . '/' . $locations . '.php')->down();
        $db->table('maint_migrations')->where('migration', $locations)->delete();
        $resources = '2027_01_02_000001_add_resource_details';
        (require MaintenanceDatabase::PATH . '/' . $resources . '.php')->down();
        $db->table('maint_migrations')->where('migration', $resources)->delete();
        $sales = '2027_01_01_000006_add_power_provider_sales';
        (require MaintenanceDatabase::PATH . '/' . $sales . '.php')->down();
        $db->table('maint_migrations')->where('migration', $sales)->delete();
        $capacity = '2027_01_01_000005_add_circuit_capacity_and_sales';
        (require MaintenanceDatabase::PATH . '/' . $capacity . '.php')->down();
        $db->table('maint_migrations')->where('migration', $capacity)->delete();
        $network = '2027_01_01_000004_add_circuit_network_details';
        (require MaintenanceDatabase::PATH . '/' . $network . '.php')->down();
        $db->table('maint_migrations')->where('migration', $network)->delete();
        $name = '2027_01_01_000003_add_power_directory';
        (require MaintenanceDatabase::PATH . '/' . $name . '.php')->down();
        $db->table('maint_migrations')->where('migration', $name)->delete();
        $db->table('maint_providers')->insert(['id' => 7, 'name' => 'Carrier']);
        $db->table('maint_circuits')->insert(['provider_id' => 7, 'reference' => 'Edge 1']);
        self::assertSame(MaintenanceDatabase::Pending, MaintenanceDatabase::status());
        self::assertSame(MaintenanceDatabase::Ready, MaintenanceDatabase::upgrade());
        self::assertSame('Carrier', $db->table('maint_circuit_providers')->find(7)->name);
        self::assertSame(7, $db->table('maint_circuits')->value('provider_id'));
        self::assertSame(0, $db->table('maint_power_providers')->count());
    }

    public function testRestrictedDevicesAndPrivateDirectory(): void
    {
        $this->nativeFixture();
        $this->workflowRequest('circuit-providers', 'POST', ['action' => 'save', 'name' => 'Private carrier']);
        $circuit = ['action' => 'save', 'reference' => 'Sensitive ID', 'provider_id' => 1, 'device_id' => 17];
        $this->workflowRequest('circuits', 'POST', $circuit);
        $this->restrictedDevice = 17;
        self::assertStringNotContainsString('Sensitive ID', $this->workflowRequest('circuits')->render());
        try {
            $this->workflowRequest('circuits', 'GET', ['edit' => 1]);
            self::fail('Editing hidden circuit');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            self::assertSame(403, $e->getStatusCode());
        }
        try {
            $this->workflowRequest('circuits', 'POST', ['reference' => 'New'] + $circuit);
            self::fail('Assigned restricted device');
        } catch (\Illuminate\Validation\ValidationException $e) {
            self::assertArrayHasKey('device_id', $e->errors());
        }
        $this->restrictedDevice = null;
        DB::table('devices')->where('device_id', 17)->delete();
        self::assertStringContainsString('Device unavailable', $this->workflowRequest('circuits')->render());
        $this->allowed = false;
        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        $this->workflowRequest('circuit-providers');
    }

    public function testSeriesCalendarAndApproval(): void
    {
        $this->planSetup();
        $form = ['kind' => 'notice', 'title' => 'Switch work', 'message' => 'Private',
            'starts_at' => '2027-01-31T23:00', 'ends_at' => '2027-02-01T00:17'];
        $this->workflowRequest('items.store', 'POST', $form + ['tasks' => 'Check traffic', 'recipients' => 'only@example.net']);
        $items = DB::connection('maint')->table('maint_items');
        $plan = fn ($action, $args = []) => $this->workflowRequest('plan', 'POST',
            ['action' => $action, 'revision' => $this->revision(1)] + $args, 1);
        $plan('repeat', ['frequency' => 'monthly', 'copies' => 2]);
        self::assertSame(6, $items->count());
        self::assertSame('2027-02-28 23:00:00', (clone $items)->find(3)->starts_at);
        self::assertSame('2027-04-01 00:17:00', (clone $items)->find(5)->ends_at);
        self::assertEmpty((clone $items)->find(3)->recipients);
        self::assertSame(3, (clone $items)->find(4)->parent_id);
        $calendar = $this->workflowRequest('calendar', 'GET', ['date' => '2027-01-31'])->render();
        self::assertStringContainsString('draggable="true"', $calendar);
        $edit = $this->workflowRequest('items.edit', 'GET', ['move' => '2027-02-05', 'revision' => $this->revision(1)], 1)->render();
        self::assertStringContainsString('2027-02-06T00:17', $edit);
        self::assertSame('2027-01-31 23:00:00', (clone $items)->find(1)->starts_at);
        $plan('request');
        try {
            $plan('approve');
            self::fail('Self approval');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            self::assertSame(403, $e->getStatusCode());
        }
        $publish = fn () => $this->workflowRequest('progress.store', 'POST', $form + [
            'audience' => 'public', 'status' => 'scheduled', 'body' => 'Scheduled work'], 1);
        try {
            $publish();
            self::fail('Published while pending');
        } catch (\Illuminate\Validation\ValidationException $e) {
            self::assertArrayHasKey('review', $e->errors());
        }
        $this->user->user_id = 12;
        $plan('reject', ['reason' => 'Review scope']);
        $this->user->user_id = 11;
        $plan('request');
        $this->user->user_id = 12;
        $plan('approve');
        $this->user->user_id = 11;
        $this->workflowRequest('items.update', 'PATCH', ['title' => 'New scope'] + $form, 1);
        self::assertSame('pending', (clone $items)->find(1)->review);
        $this->user->user_id = 12;
        $plan('approve');
        $publish();
        self::assertSame('New scope', \DRP\Maint\MaintenanceJobs::latest(1)->title);
        $html = $this->workflowRequest('items.notice')->render();
        foreach (['aria-label="Import LibreNMS schedule"', 'aria-label="My Maintenance"', 'Create series'] as $label) {
            self::assertStringContainsString($label, $html);
        }
    }

    public function testHistoryReportAndSafeExport(): void
    {
        $this->planSetup();
        $this->workflowRequest('items.store', 'POST', self::WINDOW + ['title' => '=Formula', 'message' => 'Private note', 'kind' => 'notice']);
        $this->workflowRequest('items.store', 'POST', ['kind' => 'todo', 'message' => 'Review, routing']);
        DB::connection('maint')->table('maint_items')->update(['completed_at' => '2026-12-28 12:00:00']);
        $report = $this->workflowRequest('reports');
        self::assertSame(1, $report->getData()['late']);
        self::assertStringContainsString('90', $report->render());
        self::assertStringContainsString('data-label="Minutes to close"', $report->render());
        self::assertCount(0, $this->workflowRequest('reports', 'GET', ['from' => '2026-12-29'])->getData()['records']);
        $response = $this->workflowRequest('reports', 'GET', ['csv' => 1, 'until' => '2026-12-28']);
        ob_start();
        $response->sendContent();
        $csv = ob_get_clean();
        self::assertStringContainsString("'=Formula", $csv);
        self::assertStringContainsString('"Review, routing"', $csv);
        self::assertStringNotContainsString('Private note', $csv);
    }

    public function testSubscriberOverdueCadenceAndRemoval(): void
    {
        $this->planSetup();
        $clock = \Carbon\CarbonImmutable::parse('2026-12-28 11:35:00', 'UTC');
        \Carbon\Carbon::setTestNow($clock);
        try {
            $this->saveRules(['customer' => ['overdue'], 'repeat_hours' => 1]);
            $subscribe = ['action' => 'add', 'email' => 'Customer@example.net'];
            try {
                $this->workflowRequest('subscribers', 'POST', $subscribe);
                self::fail('Missing consent');
            } catch (\Illuminate\Validation\ValidationException $e) {
                self::assertArrayHasKey('consent', $e->errors());
            }
            $this->workflowRequest('subscribers', 'POST', $subscribe + ['consent' => 1]);
            self::assertStringContainsString('customer@example.net', $this->workflowRequest('subscribers')->render());
            $this->workflowRequest('items.store', 'POST', self::WINDOW + ['kind' => 'notice', 'title' => 'Work', 'message' => 'SECRET']);
            $this->workflowRequest('progress.store', 'POST', self::WINDOW + ['audience' => 'public', 'status' => 'working', 'body' => 'Update'], 1);
            $sent = [];
            $mail = function ($to, $subject, $body) use (&$sent) {
                $sent[] = [$to, $body];
                return true;
            };
            $tick = fn () => \DRP\Maint\MaintenanceJobs::run($this->plugins, $mail);
            $tick();
            $tick();
            self::assertCount(1, $sent);
            self::assertSame('customer@example.net', $sent[0][0]);
            self::assertStringNotContainsString('SECRET', $sent[0][1]);
            \Carbon\Carbon::setTestNow($clock->addHour());
            $tick();
            self::assertCount(2, $sent);
            $this->workflowRequest('subscribers', 'POST', ['action' => 'remove', 'id' => 1]);
            \Carbon\Carbon::setTestNow($clock->addHours(2));
            $tick();
            self::assertCount(2, $sent);
        } finally {
            \Carbon\Carbon::setTestNow();
        }
    }

    public function testTimedRemindersAutomaticStartAndMailPrivacy(): void
    {
        $this->planSetup();
        $clock = \Carbon\CarbonImmutable::parse('2026-12-27 10:30:00', 'UTC');
        \Carbon\Carbon::setTestNow($clock);
        try {
            $messages = [];
            $send = function ($to, $subject, $body) use (&$messages) {
                $messages[$to][] = $subject . $body;
                return true;
            };
            $tick = fn () => \DRP\Maint\MaintenanceJobs::run($this->plugins, $send);
            $events = ['day', 'hour', 'working', 'scheduled', 'completed', 'overdue'];
            $this->saveRules(['start' => 1, 'customer' => $events, 'team' => $events]);
            $this->workflowRequest('items.store', 'POST', ['title' => 'Network'] + self::WINDOW + [
                'kind' => 'notice', 'message' => 'SECRET', 'technician_id' => 11, 'supporting' => [12],
                'recipients' => 'customer@example.net', 'auto_start' => 1,
            ]);
            $this->workflowRequest('progress.store', 'POST', self::WINDOW + [
                'audience' => 'public', 'status' => 'scheduled', 'title' => 'Network', 'body' => 'Public maintenance',
            ], 1);
            $tick();
            $tick();
            self::assertCount(2, $messages['customer@example.net']);
            self::assertStringContainsString('Network', $messages['customer@example.net'][0]);
            self::assertStringContainsString('Network', $messages['avery@example.net'][0]);
            \Carbon\Carbon::setTestNow($clock->addHours(23));
            $tick();
            \Carbon\Carbon::setTestNow($clock->addDay());
            $tick();
            $tick();
            self::assertCount(4, $messages['customer@example.net']);
            self::assertStringContainsString('Public start', $this->customerPage()->getContent());
            self::assertCount(4, $messages['avery@example.net']);
            self::assertCount(4, $messages['taylor@example.net']);
            \Carbon\Carbon::setTestNow($clock->addHours(26));
            $tick();
            self::assertNull(DB::connection('maint')->table('maint_items')->value('completed_at'));
            $this->workflowRequest('items.complete', 'POST', [], 1);
            $tick();
            self::assertCount(6, $messages['customer@example.net']);
            self::assertStringNotContainsString('SECRET', implode('', $messages['customer@example.net']));
            self::assertStringContainsString('SECRET', implode('', $messages['avery@example.net']));
        } finally {
            \Carbon\Carbon::setTestNow();
        }
    }

    public function testChecklistAssignmentsAndAutomaticEndRequireOptIn(): void
    {
        $create = $this->nativeFixture();
        DB::table('users')->insert(['user_id' => 11, 'enabled' => 1, 'username' => 'Avery', 'email' => 'avery@example.net']);
        $this->workflowRequest('native', 'POST', $create, 1);
        $this->saveRules(['end' => 1, 'team' => ['assigned','expiry']]);
        $this->workflowRequest('checklist', 'POST', ['operation' => 'add', 'tasks' => 'Check fiber'], 1);
        $this->workflowRequest('checklist', 'POST', ['operation' => 'assign', 'task' => 2, 'technician_id' => 11], 1);
        self::assertSame(11, DB::connection('maint')->table('maint_items')->find(2)->technician_id);
        DB::connection('maint')->table('maint_items')->where('id', 1)->update(['technician_id' => 11]);
        $subjects = [];
        \DRP\Maint\MaintenanceJobs::run($this->plugins, function ($email, $subject) use (&$subjects) {
            $subjects[] = $subject;
            return true;
        });
        self::assertStringContainsString('Suppression ending', implode('', $subjects));
        self::assertStringContainsString('Assignment', implode('', $subjects));
        $stop = DB::table('alert_schedule')->value('end');
        $this->workflowRequest('items.complete', 'POST', ['close_unfinished' => 1, 'end_native' => 1], 1);
        self::assertLessThan($stop, DB::table('alert_schedule')->value('end'));
    }

    public function testDefaultSilenceAndWithdrawalBeforeDelivery(): void
    {
        $this->planSetup();
        $db = DB::connection('maint');
        $fields = ['title' => 'North district'] + self::WINDOW + ['kind' => 'notice', 'message' => 'Internal', 'recipients' => 'customer@example.net'];
        $this->workflowRequest('items.store', 'POST', $fields);
        $post = self::WINDOW + ['audience' => 'public', 'title' => 'Fiber', 'status' => 'scheduled', 'body' => 'Work'];
        $this->workflowRequest('progress.store', 'POST', $post, 1);
        self::assertSame(0, $db->table('maint_deliveries')->count());
        $this->saveRules(['customer' => ['update']]);
        $this->workflowRequest('progress.store', 'POST', $post, 1);
        self::assertSame(1, $db->table('maint_deliveries')->count());
        \DRP\Maint\MaintenanceJobs::run($this->plugins, fn () => false);
        self::assertSame(1, $db->table('maint_deliveries')->value('attempts'));
        $this->workflowRequest('progress.withdraw', 'POST', [], 1);
        self::assertSame(0, $db->table('maint_deliveries')->count());
    }

    public function testCalendarConflictsAndLocation(): void
    {
        $this->nativeFixture();
        $row = (array) DB::connection('maint')->table('maint_items')->find(1);
        unset($row['id']);
        DB::connection('maint')->table('maint_items')->insert($row);
        $html = $this->workflowRequest('calendar', 'GET', ['device' => 'core', 'location' => 'office'])->render();
        self::assertStringContainsString('Check overlap', $html);
        self::assertStringNotContainsString('Private repair', $this->workflowRequest('calendar', 'GET', ['device' => 'missing'])->render());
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
            || $name === 'device.maintenance' || str_starts_with($name, 'widget.maint-'));
        self::assertContains('maint.items.preview', $names);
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
