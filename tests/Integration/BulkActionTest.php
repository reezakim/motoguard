<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Integration;

/** Pilih banyak di tabel: hapus penyewa/unit/sewa, tandai/hapus insiden. Aturan sama dengan aksi satu per satu. */
final class BulkActionTest extends DbTestCase
{
    private function renter(int $id, bool $blacklisted = false): void
    {
        self::pdo()->prepare(
            "INSERT INTO renters (id, code, name, nik_hmac, nik_masked, phone_hmac, phone_masked, gender, birth_date, verification, blacklisted)
             VALUES (?, ?, 'Uji', ?, 'm', ?, 'm', 'L', '1990-01-01', 'lolos', ?)",
        )->execute([$id, sprintf('PNY-%03d', $id), "n{$id}", "p{$id}", (int) $blacklisted]);
    }

    private function rental(int $id, int $renter, int $unit, string $status): void
    {
        self::pdo()->prepare(
            "INSERT INTO rentals (id, code, unit_id, renter_id, start_at, end_at, status, daily_rate, total)
             VALUES (?, ?, ?, ?, '2026-12-01 01:00:00', '2026-12-02 01:00:00', ?, 100000, 100000)",
        )->execute([$id, sprintf('TRX-2026-%04d', $id), $unit, $renter, $status]);
    }

    private function num(string $sql): int
    {
        return (int) self::pdo()->query($sql)->fetchColumn();
    }

    public function testBulkRenterDeleteSkipsBlacklistedAndOpenRentalsWithReasons(): void
    {
        $this->login('admin');
        $this->unit(1);
        $this->renter(1);
        $this->renter(2, true);
        $this->renter(3);
        $this->rental(1, 3, 1, 'dipesan');

        [$st, $body] = $this->api('POST', '/api/renters/bulk-delete', ['ids' => [1, 2, 3]]);
        self::assertSame(422, $st, 'wajib mengetik HAPUS');
        self::assertArrayHasKey('confirm', $body['error']['fields']);

        [$st, $body] = $this->api('POST', '/api/renters/bulk-delete', ['ids' => [1, 2, 3, 99], 'confirm' => 'hapus']);
        self::assertSame(200, $st);
        self::assertSame([[1, 'PNY-001', 'dihapus']], array_map(fn(array $d): array => [$d['id'], $d['label'], $d['result']], $body['done']));
        self::assertSame([2, 3, 99], array_column($body['skipped'], 'id'));
        self::assertStringContainsString('blacklist', $body['skipped'][0]['reason']);
        self::assertStringContainsString('TRX-2026-0001', $body['skipped'][1]['reason']);
        self::assertSame('PNY-002', $body['skipped'][0]['label']);
        self::assertSame(2, $this->num('SELECT COUNT(*) FROM renters'));
        self::assertSame(1, $this->num("SELECT COUNT(*) FROM audit_logs WHERE action = 'renter_deleted'"));
    }

    public function testBulkDeleteIsAdminOnlyAndNeedsIds(): void
    {
        $this->login('petugas');
        self::assertSame(403, $this->api('POST', '/api/renters/bulk-delete', ['ids' => [1], 'confirm' => 'HAPUS'])[0]);
        self::assertSame(403, $this->api('POST', '/api/rentals/bulk-delete', ['ids' => [1], 'confirm' => 'HAPUS'])[0]);
        self::assertSame(403, $this->api('POST', '/api/alerts/bulk-delete', ['ids' => [1], 'confirm' => 'HAPUS'])[0]);

        self::pdo()->exec("UPDATE users SET role = 'admin' WHERE id = 1");
        [$st, $body] = $this->api('POST', '/api/rentals/bulk-delete', ['ids' => [], 'confirm' => 'HAPUS']);
        self::assertSame(422, $st);
        self::assertArrayHasKey('ids', $body['error']['fields']);
        self::assertSame(422, $this->api('POST', '/api/rentals/bulk-delete', ['ids' => range(1, 201), 'confirm' => 'HAPUS'])[0]);
    }

    public function testRentalDeleteRemovesPhoneTrailAndAlertsButKeepsRiskAndRefusesActive(): void
    {
        $this->login('admin');
        $this->unit(1);
        $this->unit(2, 'disewa');
        $this->renter(1);
        $this->rental(1, 1, 1, 'selesai');
        $this->rental(2, 1, 2, 'aktif');
        $this->rental(3, 1, 1, 'batal');
        $db = self::pdo();
        $db->exec("INSERT INTO devices (id, unit_id, rental_id, kind, revoked_at) VALUES ('mg-aaaaaaaaaaaaaaaaaaaa', 1, 1, 'phone', '2026-12-02 01:00:00')");
        $db->exec("INSERT INTO positions (device_id, unit_id, recorded_at, lat, lng) VALUES
            ('mg-aaaaaaaaaaaaaaaaaaaa', 1, '2026-12-01 02:00:00', -6.9, 107.6), ('mg-aaaaaaaaaaaaaaaaaaaa', 1, '2026-12-01 03:00:00', -6.91, 107.61)");
        $db->exec("UPDATE unit_live SET recorded_at = '2026-12-01 03:00:00' WHERE unit_id = 1");
        $db->exec("INSERT INTO alerts (unit_id, rental_id, type, severity, message, created_at) VALUES (1, 1, 'signal_lost', 'bahaya', 'x', '2026-12-01 04:00:00')");
        $db->exec("INSERT INTO risk_events (renter_id, rental_id, kind, points, created_at) VALUES (1, 1, 'telat', 2, '2026-12-02 03:00:00')");
        $db->exec('UPDATE renters SET risk_score = 2 WHERE id = 1');

        [$st, $body] = $this->api('POST', '/api/rentals/1/delete', ['confirm' => 'TRX-2026-0002']);
        self::assertSame(422, $st, 'kode transaksi salah');

        [$st, $body] = $this->api('POST', '/api/rentals/bulk-delete', ['ids' => [1, 2, 3], 'confirm' => 'HAPUS']);
        self::assertSame(200, $st);
        self::assertSame([1, 3], array_column($body['done'], 'id'));
        self::assertSame(2, $body['done'][0]['positions']);
        self::assertSame(1, $body['done'][0]['alerts']);
        self::assertSame([2], array_column($body['skipped'], 'id'));
        self::assertStringContainsString('Tandai kembali', $body['skipped'][0]['reason']);

        self::assertSame(0, $this->num("SELECT COUNT(*) FROM positions WHERE device_id LIKE 'mg-%'"));
        self::assertSame(0, $this->num("SELECT COUNT(*) FROM devices WHERE kind = 'phone'"));
        self::assertSame(0, $this->num('SELECT COUNT(*) FROM alerts'));
        self::assertSame(1, $this->num('SELECT COUNT(*) FROM unit_live WHERE unit_id = 1 AND lat IS NULL'), 'posisi HP terakhir di unit ikut hilang');
        self::assertSame(1, $this->num('SELECT COUNT(*) FROM unit_live WHERE unit_id = 2 AND lat IS NOT NULL'));
        self::assertSame(1, $this->num('SELECT COUNT(*) FROM risk_events WHERE rental_id IS NULL'), 'skor risiko tidak ikut terhapus');
        self::assertSame(2, $this->num('SELECT risk_score FROM renters WHERE id = 1'));
        self::assertSame(['TRX-2026-0002'], self::pdo()->query('SELECT code FROM rentals')->fetchAll(\PDO::FETCH_COLUMN));
        self::assertSame(2, $this->num("SELECT COUNT(*) FROM audit_logs WHERE action = 'rental_deleted'"));
    }

    public function testBulkUnitDeleteDeactivatesUnitsWithHistory(): void
    {
        $this->login('petugas');
        $this->unit(1);
        $this->unit(2);
        $this->unit(3, 'disewa');
        $this->renter(1);
        $this->rental(1, 1, 2, 'selesai');

        [$st, $body] = $this->api('POST', '/api/units/bulk-delete', ['ids' => [1, 2, 3], 'confirm' => 'HAPUS']);
        self::assertSame(200, $st);
        self::assertSame(['hapus', 'nonaktif'], array_column($body['done'], 'result'));
        self::assertSame('D 1003 AB', $body['skipped'][0]['label']);
        self::assertSame([2 => 'nonaktif', 3 => 'disewa'], self::pdo()->query('SELECT id, status FROM units ORDER BY id')->fetchAll(\PDO::FETCH_KEY_PAIR));
    }

    public function testBulkAckAndDeleteAlerts(): void
    {
        $this->unit(1);
        self::pdo()->exec("INSERT INTO alerts (id, unit_id, type, severity, message, created_at) VALUES
            (1, 1, 'signal_lost', 'bahaya', 'a', '2026-12-01 01:00:00'), (2, 1, 'overdue', 'bahaya', 'b', '2026-12-01 02:00:00')");
        $this->login('petugas');
        [$st, $body] = $this->api('POST', '/api/alerts/bulk-ack', ['ids' => [1, 2]]);
        self::assertSame(200, $st);
        self::assertCount(2, $body['done']);
        self::assertSame(0, $this->num('SELECT COUNT(*) FROM alerts WHERE ack_at IS NULL'));
        self::assertSame(2, $this->num("SELECT COUNT(*) FROM alert_actions WHERE action = 'ack'"));
        self::assertSame('Sudah ditangani.', $this->api('POST', '/api/alerts/bulk-ack', ['ids' => [1]])[1]['skipped'][0]['reason']);

        self::pdo()->exec("UPDATE users SET role = 'admin' WHERE id = 1");
        [$st, $body] = $this->api('POST', '/api/alerts/bulk-delete', ['ids' => [1, 2], 'confirm' => 'HAPUS']);
        self::assertSame(200, $st);
        self::assertSame(0, $this->num('SELECT COUNT(*) FROM alerts'));
        self::assertSame(0, $this->num('SELECT COUNT(*) FROM alert_actions'));
    }
}
