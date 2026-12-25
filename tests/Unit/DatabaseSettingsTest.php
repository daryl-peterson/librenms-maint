<?php

namespace DRP\Maint\Tests\Unit;

use DRP\Maint\DatabaseSettings;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Facade;
use PHPUnit\Framework\TestCase;

final class DatabaseSettingsTest extends TestCase
{
    private Container $previous;
    private Encrypter $cipher;

    protected function setUp(): void
    {
        $this->previous = Container::getInstance();
        $app = new Container();
        Container::setInstance($app);
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($app);
        $this->cipher = new Encrypter(random_bytes(32), 'AES-256-CBC');
        $app->instance('encrypter', $this->cipher);
        $app->instance('config', new Repository([
            'maint' => ['connection' => [
                'driver' => 'mysql', 'host' => 'localhost', 'port' => 3306,
                'username' => 'default', 'password' => 'default-secret',
            ]],
        ]));
    }

    protected function tearDown(): void
    {
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($this->previous);
        Container::setInstance($this->previous);
    }

    public function testSavedLoginCannotOverrideDriverOrExposePassword(): void
    {
        $saved = ['driver' => 'sqlite', 'username' => 'operator', 'password' => 'private'];
        DatabaseSettings::configure(['database_auth' => $this->cipher->encryptString(json_encode($saved))]);

        self::assertSame('mysql', config('database.connections.maint.driver'));
        self::assertSame('private', config('database.connections.maint.password'));
        self::assertSame(['host' => 'localhost', 'port' => 3306, 'username' => 'operator'], DatabaseSettings::display());
    }

    public function testUnreadableLoginDoesNotFallBackToDefaultCredentials(): void
    {
        DatabaseSettings::configure(['database_auth' => 'unreadable']);
        self::assertNull(config('database.connections.maint.username'));
        self::assertNull(config('database.connections.maint.password'));
    }
}
