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

    /** Masuk sebagai user (dibuat bila perlu) tanpa hashing lambat. */
    protected function login(string $role = 'admin'): int
    {
        self::pdo()->exec("INSERT IGNORE INTO users (id, email, name, password_hash, role) VALUES (1, 'uji@motoguard.test', 'Petugas Uji', 'x', '{$role}')");
        $this->session->set('user_id', 1);

        return 1;
    }

    /**
     * Panggil API JSON dengan sesi + CSRF.
     *
     * @param array<string, mixed> $body
     *
     * @return array{0: int, 1: mixed}
     */
    protected function api(string $method, string $path, array $body = []): array
    {
        $query = [];
        if (str_contains($path, '?')) {
            [$path, $qs] = explode('?', $path, 2);
            parse_str($qs, $query);
        }
        $res = $this->app()->kernel()->handle(new Request($method, $path, $query, $body, [
            'accept' => 'application/json', 'x-csrf-token' => $this->app()->csrf()->token(),
        ]));

        return [$res->status, $res->jsonBody()];
    }

    /** Unit + device + unit_live minimal. */
    protected function unit(int $id, string $status = 'tersedia', int $rate = 100000): void
    {
        $db = self::pdo();
        $db->prepare('INSERT INTO units (id, code, plate, model, daily_rate, status) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$id, sprintf('MTR-%03d', $id), sprintf('D %d AB', 1000 + $id), 'Honda Uji', $rate, $status]);
        $db->prepare("INSERT INTO devices (id, unit_id, kind) VALUES (?, ?, 'tracker')")->execute([sprintf('sim-%02d', $id), $id]);
        $db->prepare("INSERT INTO unit_live (unit_id, lat, lng, live_state, recorded_at) VALUES (?, -6.8915, 107.617, 'parkir', ?)")
            ->execute([$id, $this->clock->now()->format('Y-m-d H:i:s.v')]);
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
