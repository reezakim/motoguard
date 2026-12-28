<?php

declare(strict_types=1);

namespace MotoGuard\Support;

use PDO;

final class Db
{
    private static ?PDO $shared = null;

    public static function connect(?string $dbName = null): PDO
    {
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            Env::get('DB_HOST', 'db'),
            Env::int('DB_PORT', 3306),
            $dbName ?? Env::require('DB_NAME'),
        );
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STRINGIFY_FETCHES => false,
        ];

        $ca = Env::get('DB_SSL_CA', '');
        if ($ca !== '') {
            $options[\Pdo\Mysql::ATTR_SSL_CA] = $ca;
        }

        $pdo = new PDO($dsn, Env::require('DB_USER'), Env::get('DB_PASS', ''), $options);
        $pdo->exec("SET time_zone = '+00:00'");

        return $pdo;
    }

    /** Koneksi bersama per proses (lazy). */
    public static function shared(): PDO
    {
        return self::$shared ??= self::connect();
    }

    public static function setShared(?PDO $pdo): void
    {
        self::$shared = $pdo;
    }

    /** Tunggu DB siap sampai $seconds detik. */
    public static function waitFor(int $seconds, ?string $dbName = null): PDO
    {
        $deadline = time() + $seconds;
        while (true) {
            try {
                return self::connect($dbName);
            } catch (\PDOException $e) {
                if (time() >= $deadline) {
                    throw $e;
                }
                usleep(1_000_000);
            }
        }
    }
}
