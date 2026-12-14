<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Unit;

use MotoGuard\Http\Kernel;
use PHPUnit\Framework\TestCase;

final class DbDownTest extends TestCase
{
    public function testConnectionFailuresAreDbDown(): void
    {
        foreach ([
            'SQLSTATE[HY000] [2002] Connection refused',
            'SQLSTATE[HY000]: General error: 2006 MySQL server has gone away',
            'SQLSTATE[08S01]: Communication link failure: 1053 Server shutdown in progress',
            'SQLSTATE[HY000] [2002] php_network_getaddresses: getaddrinfo for db failed',
        ] as $msg) {
            self::assertTrue(Kernel::isDbDown(new \PDOException($msg)), $msg);
        }
    }

    public function testSqlErrorsAreNot(): void
    {
        self::assertFalse(Kernel::isDbDown(new \PDOException("SQLSTATE[42S02]: Base table or view not found: 1146 Table 'x' doesn't exist")));
        self::assertFalse(Kernel::isDbDown(new \PDOException('SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry')));
    }
}
