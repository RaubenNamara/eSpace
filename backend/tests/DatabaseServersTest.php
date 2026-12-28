<?php

declare(strict_types=1);

use eSpace\Config\Config;
use PHPUnit\Framework\TestCase;

/**
 * Where Tusome's databases are (docs/database-scaling.md): the default server, a school's named
 * server (schools.db_server -> DB_SERVER_<NAME>_*), a read replica, and persistent connections.
 */
final class DatabaseServersTest extends TestCase
{
    private const KEYS = [
        'DB_HOST', 'DB_PORT', 'DB_USER', 'DB_PASS', 'DB_PERSISTENT',
        'DB_READ_HOST', 'DB_READ_PORT', 'DB_READ_USER', 'DB_READ_PASS',
        'DB_SERVER_EAST_1_HOST', 'DB_SERVER_EAST_1_PORT', 'DB_SERVER_EAST_1_USER', 'DB_SERVER_EAST_1_PASS',
        'DB_SERVER_EAST_1_READ_HOST',
    ];
    private array $saved = [];

    protected function setUp(): void
    {
        require_once dirname(__DIR__) . '/config/Config.php';
        Config::load();
        foreach (self::KEYS as $k) {
            $this->saved[$k] = Config::get($k);
            Config::set($k, '');
        }
        Config::set('DB_HOST', 'main.db');
        Config::set('DB_PORT', '3306');
        Config::set('DB_USER', 'tusome');
        Config::set('DB_PASS', 'secret');
    }

    protected function tearDown(): void
    {
        foreach ($this->saved as $k => $v) {
            Config::set($k, $v);
        }
    }

    public function testNoNameIsTheDefaultServer(): void
    {
        $s = Config::databaseServer(null);
        $this->assertSame(['name' => null, 'host' => 'main.db', 'port' => 3306, 'username' => 'tusome', 'password' => 'secret'], $s);
    }

    public function testANamedServerReadsItsOwnSettingsAndFallsBackForTheRest(): void
    {
        Config::set('DB_SERVER_EAST_1_HOST', 'east.db');
        Config::set('DB_SERVER_EAST_1_PASS', 'east-secret');
        $s = Config::databaseServer('east-1');
        $this->assertSame('east-1', $s['name']);
        $this->assertSame('east.db', $s['host']);
        $this->assertSame(3306, $s['port']);
        $this->assertSame('tusome', $s['username']);
        $this->assertSame('east-secret', $s['password']);
    }

    public function testAnUnknownOrOddNameIsTheDefaultServer(): void
    {
        $this->assertSame('main.db', Config::databaseServer('nowhere')['host']);
        $this->assertSame('main.db', Config::databaseServer('../../etc')['host']);
        $this->assertSame('main.db', Config::databaseServer('')['host']);
    }

    public function testNoReplicaUnlessOneIsSet(): void
    {
        $this->assertNull(Config::readServer(null));
        Config::set('DB_READ_HOST', 'replica.db');
        $r = Config::readServer(null);
        $this->assertSame('replica.db', $r['host']);
        $this->assertSame('tusome', $r['username'], 'login defaults to the primary\'s');
    }

    public function testANamedServerHasItsOwnReplica(): void
    {
        Config::set('DB_READ_HOST', 'replica.db');
        Config::set('DB_SERVER_EAST_1_HOST', 'east.db');
        $this->assertNull(Config::readServer('east-1'), 'the default server\'s replica is not the east server\'s');
        Config::set('DB_SERVER_EAST_1_READ_HOST', 'east-replica.db');
        $this->assertSame('east-replica.db', Config::readServer('east-1')['host']);
    }

    public function testPersistentConnectionsOnlyWhenAskedFor(): void
    {
        $this->assertArrayNotHasKey(\PDO::ATTR_PERSISTENT, Config::pdoOptions());
        Config::set('DB_PERSISTENT', 'true');
        $this->assertTrue(Config::pdoOptions()[\PDO::ATTR_PERSISTENT]);
    }
}
