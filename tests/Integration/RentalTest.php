<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Integration;

use MotoGuard\Support\FixedClock;

final class RentalTest extends DbTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // 09/12/2026 10:00 WIB
        $this->clock = new FixedClock(new \DateTimeImmutable('2026-12-09 03:00:00', new \DateTimeZone('UTC')));
        $this->login();
        $this->unit(1, 'tersedia', 100000);
        $this->unit(2, 'perawatan');
        $this->unit(3, 'tersedia', 100000);
        self::pdo()->exec("INSERT INTO zones (id, name, kind, polygon, is_default) VALUES (1, 'Kota Bandung', 'izin', '[]', 1)");
        $ins = self::pdo()->prepare("INSERT INTO renters (id, code, name, nik_hmac, nik_masked, phone_hmac, phone_masked, gender, birth_date, verification, blacklisted) VALUES (?, ?, ?, 'h', 'm', 'h', 'm', 'L', '1990-01-01', ?, ?)");
        $ins->execute([1, 'PNY-001', 'Dadang', 'lolos', 0]);
        $ins->execute([2, 'PNY-002', 'Ditolak', 'ditolak', 0]);
        $ins->execute([3, 'PNY-003', 'Ganda', 'perlu_cek_manual', 0]);
        $ins->execute([4, 'PNY-004', 'Hitam', 'lolos', 1]);
    }

    /**
     * @param array<string, mixed> $over
     *
     * @return array<string, mixed>
     */
    private function form(array $over = []): array
    {
        return $over + ['renter_id' => 1, 'unit_id' => 1, 'zone_id' => 1, 'start' => '2026-12-09T10:00', 'end' => '2026-12-10T12:00', 'payment' => 'sebagian'];
    }

    public function testRenterBlockedByR1R2R3(): void
    {
        foreach ([2 => 'R1', 3 => 'R2', 4 => 'R3'] as $id => $rule) {
            [$st, $body] = $this->api('POST', '/api/rentals', $this->form(['renter_id' => $id]));
            self::assertSame(422, $st);
            self::assertStringContainsString($rule, $body['error']['fields']['renter_id']);
        }
        self::assertSame(0, (int) self::pdo()->query('SELECT COUNT(*) FROM rentals')->fetchColumn());
    }

    public function testCreateComputesBaseFeeAndCode(): void
    {
        [$st, $body] = $this->api('POST', '/api/rentals', $this->form());
        self::assertSame(201, $st);
        self::assertSame('TRX-2026-0001', $body['code']);
        self::assertSame(200000, $body['base_fee'], '26 jam → 2 hari');
        $row = self::pdo()->query('SELECT status, start_at FROM rentals')->fetch();
        self::assertSame(['status' => 'dipesan', 'start_at' => '2026-12-09 03:00:00.000'], $row);
        self::assertSame('tersedia', self::pdo()->query('SELECT status FROM units WHERE id = 1')->fetchColumn());
    }

    public function testConflictAndMaintenanceRejected(): void
    {
        $this->api('POST', '/api/rentals', $this->form());
        [$st, $body] = $this->api('POST', '/api/rentals', $this->form(['start' => '2026-12-10T08:00', 'end' => '2026-12-11T08:00']));
        self::assertSame(422, $st);
        self::assertStringStartsWith('Bentrok dengan TRX-2026-0001', $body['error']['fields']['unit_id']);
        // Tepat bersambung boleh.
        self::assertSame(201, $this->api('POST', '/api/rentals', $this->form(['start' => '2026-12-10T12:00', 'end' => '2026-12-11T08:00']))[0]);
        [, $body] = $this->api('POST', '/api/rentals', $this->form(['unit_id' => 2]));
        self::assertStringContainsString('perawatan', $body['error']['fields']['unit_id']);
    }

    public function testInvalidTimes(): void
    {
        [, $body] = $this->api('POST', '/api/rentals', $this->form(['start' => '2026-12-08T10:00']));
        self::assertArrayHasKey('start', $body['error']['fields']);
        [, $body] = $this->api('POST', '/api/rentals', $this->form(['end' => '2026-12-09T09:00']));
        self::assertArrayHasKey('end', $body['error']['fields']);
        [, $body] = $this->api('POST', '/api/rentals', $this->form(['end' => '2027-01-20T09:00']));
        self::assertStringContainsString('Maksimal', $body['error']['fields']['end']);
    }

    public function testActivateMarksUnitRentedAndCancelRules(): void
    {
        [, $a] = $this->api('POST', '/api/rentals', $this->form(['activate' => true]));
        self::assertSame('aktif', self::pdo()->query("SELECT status FROM rentals WHERE id = {$a['id']}")->fetchColumn());
        self::assertSame('disewa', self::pdo()->query('SELECT status FROM units WHERE id = 1')->fetchColumn());
        self::assertSame(409, $this->api('POST', "/api/rentals/{$a['id']}/cancel")[0], 'aktif tidak bisa dibatalkan');

        [, $b] = $this->api('POST', '/api/rentals', $this->form(['start' => '2026-12-10T12:00', 'end' => '2026-12-11T12:00']));
        // Serah terima 1 jam lebih awal tidak menambah hari.
        [, $c] = $this->api('POST', '/api/rentals', $this->form(['unit_id' => 3, 'start' => '2026-12-09T11:00', 'end' => '2026-12-10T11:00']));
        $this->api('POST', "/api/rentals/{$c['id']}/activate");
        self::assertSame(['2026-12-09 03:00:00.000', 100000], array_values(self::pdo()->query("SELECT start_at, base_fee FROM rentals WHERE id = {$c['id']}")->fetch(\PDO::FETCH_NUM)));

        [$st, $body] = $this->api('POST', "/api/rentals/{$b['id']}/activate");
        self::assertSame(409, $st);
        self::assertStringContainsString('2 jam', $body['error']['message']);
        self::assertSame(200, $this->api('POST', "/api/rentals/{$b['id']}/cancel")[0]);
        self::assertSame('batal', self::pdo()->query("SELECT status FROM rentals WHERE id = {$b['id']}")->fetchColumn());
    }

    public function testPagesRender(): void
    {
        $this->api('POST', '/api/rentals', $this->form(['activate' => true]));
        foreach (['/sewa', '/sewa?baru=1&unit=1&renter=1', '/sewa?id=1', '/sewa?f=semua&q=dadang'] as $path) {
            [$p, $qs] = array_pad(explode('?', $path, 2), 2, '');
            parse_str($qs, $query);
            $res = $this->app()->kernel()->handle(new \MotoGuard\Http\Request('GET', $p, $query, [], []));
            self::assertSame(200, $res->status, $path);
        }
    }
}
