<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Integration;

use MotoGuard\Rental\Returns;
use MotoGuard\Support\FixedClock;

final class ReturnTest extends DbTestCase
{
    private function at(string $utc): void
    {
        $this->clock = new FixedClock($utc);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->login();
        $this->unit(1, 'disewa', 120000);
        self::pdo()->exec("INSERT INTO renters (id, code, name, nik_hmac, nik_masked, phone_hmac, phone_masked, gender, birth_date, verification) VALUES (1, 'PNY-001', 'Dadang', 'h', 'm', 'h', 'm', 'L', '1990-01-01', 'lolos')");
        // Sewa 1 hari: 09/12 01:00Z → 10/12 01:00Z, tarif 120.000.
        self::pdo()->exec("INSERT INTO rentals (id, code, unit_id, renter_id, start_at, end_at, status, payment, daily_rate, base_fee, total)
            VALUES (1, 'TRX-2026-0001', 1, 1, '2026-12-09 01:00', '2026-12-10 01:00', 'aktif', 'sebagian', 120000, 120000, 120000)");
        // Keluar zona 195 menit (03:00–06:15), lalu keluar lagi 10 menit sebelum kembali tanpa kembali ke zona.
        self::pdo()->exec("INSERT INTO alerts (unit_id, rental_id, type, severity, message, created_at) VALUES
            (1, 1, 'geofence_exit', 'bahaya', 'x', '2026-12-09 03:00'), (1, 1, 'geofence_return', 'info', 'x', '2026-12-09 06:15'),
            (1, 1, 'overspeed', 'peringatan', 'x', '2026-12-09 07:00'), (1, 1, 'geofence_exit', 'bahaya', 'x', '2026-12-10 03:20')");
    }

    public function testOutsideMinutes(): void
    {
        $t = static fn(string $s) => new \DateTimeImmutable($s, new \DateTimeZone('UTC'));
        $ev = [['type' => 'geofence_exit', 'at' => $t('2026-12-09 03:00')], ['type' => 'geofence_return', 'at' => $t('2026-12-09 06:15')]];
        self::assertSame(195.0, Returns::outsideMinutes($ev, $t('2026-12-10 00:00')));
        self::assertSame(60.0, Returns::outsideMinutes([['type' => 'geofence_exit', 'at' => $t('2026-12-09 03:00')]], $t('2026-12-09 04:00')));
        self::assertSame(0.0, Returns::outsideMinutes([], $t('2026-12-09 04:00')));
    }

    public function testReturnLateComputesAllFeesAndRisk(): void
    {
        // Kembali 10/12 03:30Z = telat 2,5 jam → 3 jam × 5.000; luar zona 195 + 10 = 205 mnt → 14 blok × 5.000.
        $this->at('2026-12-10 03:30:00');
        [$st, $body] = $this->api('POST', '/api/rentals/1/return', ['payment' => 'lunas']);
        self::assertSame(200, $st, json_encode($body));
        self::assertSame(
            ['base' => 120000, 'zone' => 70000, 'late' => 15000, 'late_hours' => 3, 'total' => 205000],
            array_intersect_key($body, array_flip(['base', 'zone', 'late', 'late_hours', 'total'])),
        );
        self::assertSame(205.0, (float) $body['zone_minutes']);

        $row = self::pdo()->query('SELECT status, payment, zone_fee, late_fee, total, returned_at FROM rentals WHERE id = 1')->fetch();
        self::assertSame(['selesai', 'lunas', 70000, 15000, 205000, '2026-12-10 03:30:00.000'], array_values($row));
        self::assertSame('tersedia', self::pdo()->query('SELECT status FROM units WHERE id = 1')->fetchColumn());
        $kinds = self::pdo()->query('SELECT kind FROM risk_events ORDER BY id')->fetchAll(\PDO::FETCH_COLUMN);
        self::assertSame(['telat', 'luar_zona', 'ngebut'], $kinds);
        self::assertSame(30, (int) self::pdo()->query('SELECT risk_score FROM renters WHERE id = 1')->fetchColumn());
        self::assertSame(0, (int) self::pdo()->query('SELECT COUNT(*) FROM alerts WHERE ack_at IS NULL')->fetchColumn());
        self::assertSame(409, $this->api('POST', '/api/rentals/1/return')[0]);
    }

    public function testOnTimeUnpaidAndBlacklistSuggestion(): void
    {
        self::pdo()->exec("INSERT INTO risk_events (renter_id, kind, points) VALUES (1, 'telat_lama', 25)");
        self::pdo()->exec("DELETE FROM alerts WHERE type = 'geofence_exit' AND created_at > '2026-12-10'");
        $this->at('2026-12-10 00:30:00');
        [, $p] = $this->api('GET', '/api/rentals/1/return-preview?payment=belum');
        self::assertSame(0, $p['late']);
        self::assertSame(65000, $p['zone']);
        self::assertSame(25 + 15 + 5 + 10, $p['score_after']);
        self::assertTrue($p['suggest_blacklist']);
        [, $p] = $this->api('GET', '/api/rentals/1/return-preview?payment=lunas');
        self::assertFalse($p['suggest_blacklist'], '45 < 50');
    }

    public function testRejectsFutureReturnTime(): void
    {
        $this->at('2026-12-10 00:30:00');
        [$st, $body] = $this->api('POST', '/api/rentals/1/return', ['returned_at' => '2026-12-10T12:00', 'payment' => 'lunas']);
        self::assertSame(422, $st);
        self::assertArrayHasKey('returned_at', $body['error']['fields']);
    }

    public function testPanelRenders(): void
    {
        $this->at('2026-12-10 03:30:00');
        $res = $this->app()->kernel()->handle(new \MotoGuard\Http\Request('GET', '/sewa', ['id' => '1', 'kembali' => '1'], [], []));
        self::assertSame(200, $res->status);
        self::assertStringContainsString('Selesaikan pengembalian', $res->body);
        self::assertStringContainsString('Rp 70.000', $res->body);
    }
}
