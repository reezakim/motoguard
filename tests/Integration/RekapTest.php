<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Integration;

use MotoGuard\Support\Seeder;

final class RekapTest extends DbTestCase
{
    public function testNumbersMatchManualQueries(): void
    {
        (new Seeder(self::pdo(), str_repeat('ab', 32), $this->clock))->run('sandi-demo-uji');
        $this->login();
        [$st, $d] = $this->api('GET', '/api/rekap?p=30');
        self::assertSame(200, $st);
        $db = self::pdo();
        $f = "'" . str_replace('T', ' ', substr($d['from'], 0, 19)) . "'";
        $t = "'" . str_replace('T', ' ', substr($d['to'], 0, 19)) . "'";
        $q = static fn(string $sql) => $db->query(str_replace(['{f}', '{t}'], [$f, $t], $sql))->fetchColumn();
        self::assertSame((int) $q("SELECT COUNT(*) FROM rentals WHERE status <> 'batal' AND start_at >= {f} AND start_at < {t}"), $d['transactions']);
        self::assertSame((int) $q("SELECT SUM(total) FROM rentals WHERE status = 'selesai' AND returned_at >= {f} AND returned_at < {t}"), $d['revenue']['total']);
        self::assertSame((int) $q("SELECT SUM(zone_fee) FROM rentals WHERE status = 'selesai' AND returned_at >= {f} AND returned_at < {t}"), $d['revenue']['zone']);
        self::assertSame($d['revenue']['total'], array_sum(array_column($d['per_day'], 'value')));
        self::assertCount(30, $d['per_day']);
        self::assertSame((int) $q('SELECT COUNT(*) FROM risk_events WHERE created_at >= {f} AND created_at < {t}'), array_sum(array_column($d['violations'], 'count')));
        self::assertGreaterThan(0, $d['revenue']['total']);

        self::assertSame(422, $this->api('GET', '/api/rekap?from=2026-12-09&to=2026-12-01')[0]);
        self::assertSame(200, $this->request('GET', '/rekap')->status);
        $res = $this->app()->kernel()->handle(new \MotoGuard\Http\Request('GET', '/rekap', ['from' => 'x', 'to' => 'y'], [], []));
        self::assertSame(200, $res->status);
        self::assertStringContainsString('Periode tidak valid', $res->body);
    }
}
