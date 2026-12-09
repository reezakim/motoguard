<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Integration;

use MotoGuard\App;
use MotoGuard\Http\Request;
use MotoGuard\Http\Response;
use MotoGuard\Http\Session\ArraySession;
use MotoGuard\Support\Db;
use MotoGuard\Support\Env;
use MotoGuard\Support\FixedClock;
use MotoGuard\Support\Migrator;
use PDO;
use PHPUnit\Framework\TestCase;

/** Basis test integrasi: DB `motoguard_test` (DB_TEST_NAME), dimigrasi sekali, tabel dikosongkan tiap test. */
abstract class DbTestCase extends TestCase
{
    private static ?PDO $pdo = null;
    protected ArraySession $session;
    protected FixedClock $clock;

    protected static function pdo(): PDO
    {
        if (self::$pdo === null) {
            self::$pdo = Db::connect(Env::get('DB_TEST_NAME', 'motoguard_test'));
            (new Migrator(self::$pdo, dirname(__DIR__, 2) . '/migrations'))->run();
        }

        return self::$pdo;
    }

    protected function setUp(): void
    {
        $pdo = self::pdo();
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) {
            if ($t !== 'schema_migrations') {
                $pdo->exec('TRUNCATE TABLE `' . $t . '`');
            }
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        $this->session = new ArraySession();
        $this->clock = new FixedClock();
    }

    protected function app(): App
    {
        return new App(static fn(): PDO => self::pdo(), $this->session, $this->clock);
    }

    /**
     * @param array<string, mixed> $body
     * @param array<string, string> $headers
     */
    protected function request(string $method, string $path, array $body = [], array $headers = [], string $ip = '10.0.0.1'): Response
    {
        return $this->app()->kernel()->handle(new Request($method, $path, [], $body, $headers, [], $ip));
    }
}
