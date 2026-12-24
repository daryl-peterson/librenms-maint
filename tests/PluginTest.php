<?php

namespace DRP\Maint\Tests;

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
    private Application $app;
    private PluginManagerInterface $plugins;
    private User $user;
    private bool $allowed = true;

    public static function setUpBeforeClass(): void
    {
        // Use real LibreNMS models, but never bootstrap its application or read its .env.
        $root = getenv('LIBRENMS_ROOT') ?: '/opt/librenms';
        if (! is_file($root . '/vendor/autoload.php')) {
            self::fail('Set LIBRENMS_ROOT to a LibreNMS checkout with Composer dependencies installed.');
        }
        $loader = require $root . '/vendor/autoload.php';
        $loader->unregister();
        $loader->register(false); // Prefer the plugin under test over installed releases.
    }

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
            'view' => ['paths' => [], 'compiled' => $app->basePath('.phpunit.cache/views')],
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
        $app['router']->getRoutes()->refreshNameLookups();
        self::assertSame(':memory:', DB::connection('maint')->getDatabaseName());
    }

    private function renderPage(): string
    {
        $page = (new PluginPage)->handle();

        return view($page['content_view'], $page['settings'])->render();
    }

    public function testDatabaseSetup(): void
    {
        self::assertStringContainsString('Open Database Settings', $this->renderPage());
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
            $controller->store(Request::create('/', 'POST', compact('kind', 'message')));
        }
        $html = $this->renderPage();
        self::assertStringContainsString('&lt;switch&gt;', $html);
        self::assertStringContainsString('Check uplink', $html);
        $controller->complete(2);
        self::assertStringContainsString('No open to-dos', $this->renderPage());
        self::assertSame(2, DB::connection('maint')->table('maint_items')->count());
    }

    public function testAdminOnly(): void
    {
        $this->allowed = false;
        self::assertFalse((new PluginPage)->authorize());
        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        (new ItemController($this->plugins))->complete(1);
    }
}
