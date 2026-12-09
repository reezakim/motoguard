<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Unit;

use MotoGuard\Support\Migrator;
use PHPUnit\Framework\TestCase;

final class MigratorSplitTest extends TestCase
{
    public function testSplitsStatementsAndDropsComments(): void
    {
        $sql = "-- komentar;\nCREATE TABLE a (x INT);\n\n  -- lagi\nINSERT INTO a VALUES (1);\nSELECT 1";
        self::assertSame(['CREATE TABLE a (x INT)', 'INSERT INTO a VALUES (1)', 'SELECT 1'], Migrator::split($sql));
    }

    public function testInitMigrationHasAllTables(): void
    {
        $sql = (string) file_get_contents(dirname(__DIR__, 2) . '/migrations/001_init.sql');
        $stmts = Migrator::split($sql);
        preg_match_all('/CREATE TABLE (\w+)/', $sql, $m);
        self::assertCount(count($m[1]), $stmts);
        foreach (['users', 'login_attempts', 'zones', 'units', 'devices', 'renters', 'rentals', 'positions',
            'unit_live', 'alerts', 'risk_events', 'commands', 'sim_control'] as $t) {
            self::assertContains($t, $m[1]);
        }
    }
}
