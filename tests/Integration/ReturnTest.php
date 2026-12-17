<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Integration;

use MotoGuard\Rental\Returns;
use MotoGuard\Support\FixedClock;

/** Uji pengembalian operasional non-GPS: denda telat berbasis waktu, biaya tambahan manual beralasan, kondisi motor, dan R6. */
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
        // Meskipun ada alert legacy di DB, pengembalian operasional TIDAK boleh mengenakan biaya luar zona R4 otomatis.
        self::pdo()->exec("INSERT INTO alerts (unit_id, rental_id, type, severity, message, created_at) VALUES
            (1, 1, 'geofence_exit', 'bahaya', 'x', '2026-12-09 03:00'), (1, 1, 'overspeed', 'peringatan', 'x', '2026-12-09 07:00')");
    }

    public function testReturnFormHasConfirmationStepWithSummary(): void
    {
        $this->at('2026-12-10 03:00:00');
        $res = $this->app()->kernel()->handle(new \MotoGuard\Http\Request('GET', '/sewa', ['id' => '1', 'kembali' => '1'], [], []));
        self::assertSame(200, $res->status);
        self::assertStringContainsString('data-return-confirm', $res->body);
        self::assertStringContainsString('Selesaikan pengembalian?', $res->body);
        self::assertStringContainsString('data-rc-yes', $res->body);
        self::assertStringContainsString('data-return-submit', $res->body);
    }

    public function testOutsideMinutesLegacyHelper(): void
    {
        $t = static fn(string $s) => new \DateTimeImmutable($s, new \DateTimeZone('UTC'));
        $ev = [['type' => 'geofence_exit', 'at' => $t('2026-12-09 03:00')], ['type' => 'geofence_return', 'at' => $t('2026-12-09 06:15')]];
        self::assertSame(195.0, Returns::outsideMinutes($ev, $t('2026-12-10 00:00')));
        self::assertSame(0.0, Returns::outsideMinutes([], $t('2026-12-09 04:00')));
    }

    public function testReturnLateComputesLateFeeAndManualExtraFeeWithoutAutoR4(): void
    {
        // Kembali 10/12 03:30Z = telat 2,5 jam → 3 jam × 5.000 = 15.000.
        $this->at('2026-12-10 03:30:00');

        // Biaya tambahan manual tanpa alasan wajib ditolak 422.
        [$badSt, $badBody] = $this->api('POST', '/api/rentals/1/return', [
            'payment' => 'lunas',
            'extra_fee' => '35000',
            'extra_fee_reason' => '',
        ]);
        self::assertSame(422, $badSt);
        self::assertArrayHasKey('extra_fee_reason', $badBody['error']['fields']);

        // Biaya tambahan manual dengan alasan valid & kondisi baik → total = 120000 + 15000 + 35000 = 170000, zone = 0.
        [$st, $body] = $this->api('POST', '/api/rentals/1/return', [
            'payment' => 'lunas',
            'extra_fee' => '35000',
            'extra_fee_reason' => 'Penggantian spion kiri retak saat pemeriksaan',
            'return_condition' => 'rusak_ringan',
            'return_note' => 'Helm dan STNK lengkap',
        ]);
        self::assertSame(200, $st, json_encode($body));
        self::assertSame(0, $body['zone']);
        self::assertSame(15000, $body['late']);
        self::assertSame(3, $body['late_hours']);
        self::assertSame(35000, $body['extra_fee']);
        self::assertSame(170000, $body['total']);

        $row = self::pdo()->query('SELECT status, payment, zone_fee, late_fee, extra_fee, extra_fee_by, return_condition, total FROM rentals WHERE id = 1')->fetch();
        self::assertSame(['selesai', 'lunas', 0, 15000, 35000, 1, 'rusak_ringan', 170000], array_values($row));
        self::assertSame('tersedia', self::pdo()->query('SELECT status FROM units WHERE id = 1')->fetchColumn());

        // Risk events hanya dari keterlambatan (bukan luar_zona/ngebut GPS!).
        $kinds = self::pdo()->query('SELECT kind FROM risk_events ORDER BY id')->fetchAll(\PDO::FETCH_COLUMN);
        self::assertSame(['telat'], $kinds);
        self::assertSame(10, (int) self::pdo()->query('SELECT risk_score FROM renters WHERE id = 1')->fetchColumn());
        self::assertSame(0, (int) self::pdo()->query('SELECT COUNT(*) FROM alerts WHERE ack_at IS NULL')->fetchColumn());
        self::assertSame(409, $this->api('POST', '/api/rentals/1/return')[0]);
    }

    public function testSevereDamageSetsUnitToMaintenanceAndSuggestsBlacklist(): void
    {
        self::pdo()->exec("INSERT INTO risk_events (renter_id, kind, points) VALUES (1, 'telat_lama', 25)");
        $this->at('2026-12-10 00:30:00');

        [, $p] = $this->api('GET', '/api/rentals/1/return-preview?payment=belum&return_condition=rusak_berat');
        self::assertSame(0, $p['late']);
        self::assertSame(0, $p['zone']);
        self::assertSame(25 + 10 + 20, $p['score_after']);
        self::assertTrue($p['suggest_blacklist']);

        [$st] = $this->api('POST', '/api/rentals/1/return', [
            'payment' => 'belum',
            'return_condition' => 'rusak_berat',
            'return_note' => 'Shock depan bengkok',
        ]);
        self::assertSame(200, $st);
        self::assertSame('perawatan', self::pdo()->query('SELECT status FROM units WHERE id = 1')->fetchColumn());
    }

    public function testRejectsFutureReturnTime(): void
    {
        $this->at('2026-12-10 00:30:00');
        [$st, $body] = $this->api('POST', '/api/rentals/1/return', ['returned_at' => '2026-12-10T12:00', 'payment' => 'lunas']);
        self::assertSame(422, $st);
        self::assertArrayHasKey('returned_at', $body['error']['fields']);
    }

    public function testPanelRendersWithoutAutoR4(): void
    {
        $this->at('2026-12-10 03:30:00');
        $res = $this->app()->kernel()->handle(new \MotoGuard\Http\Request('GET', '/sewa', ['id' => '1', 'kembali' => '1'], [], []));
        self::assertSame(200, $res->status);
        self::assertStringContainsString('Selesaikan pengembalian', $res->body);
        self::assertStringContainsString('Biaya tambahan manual', $res->body);
        self::assertStringNotContainsString('Luar zona (R4)', $res->body);
    }
}
