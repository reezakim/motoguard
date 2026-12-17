<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Integration;

/**
 * Uji Phase 2: lokasi pendaftaran one-shot, titik rumah, consent, enkripsi di DB,
 * isolasi role/permission pada /api/admin/locations, Cache-Control, audit tanpa PII,
 * dan Permissions-Policy selektif.
 */
use MotoGuard\Repo\LocationRepo;

final class LocationPrivacyTest extends DbTestCase
{
    private function renterWithHome(): void
    {
        self::pdo()->prepare(
            "INSERT INTO renters (code, name, nik_hmac, nik_masked, phone_hmac, phone_masked, gender, birth_date, verification)
             VALUES ('PNY-001', 'Dewi Anggraini', ?, '3273********0042', ?, '0812****0042', 'P', '1994-09-21', 'lolos')",
        )->execute([hash('sha256', 'nik'), hash('sha256', 'hp')]);
        (new LocationRepo(self::pdo(), $this->clock))->save(
            (int) self::pdo()->lastInsertId(),
            'home',
            'map_pin',
            ['lat' => -6.920001, 'lng' => 107.615002, 'address' => ['street' => 'Jl. Mawar No. 7', 'city' => 'Bandung']],
            null,
            null,
        );
    }

    public function testStoredLocationIsEncrypted(): void
    {
        $this->renterWithHome();
        $blob = (string) self::pdo()->query('SELECT payload_ciphertext FROM renter_locations')->fetchColumn();
        self::assertNotSame('', $blob);
        self::assertStringNotContainsString('Mawar', $blob);
        self::assertStringNotContainsString('-6.920001', $blob);
    }

    public function testAdminLocationMapEnforcesPermissionsCacheHeadersAndAuditWithoutPii(): void
    {
        $this->renterWithHome();

        // Petugas tanpa izin `view_precise_location` ditolak 403.
        self::pdo()->exec("INSERT INTO users (email, name, password_hash, role) VALUES ('staff1@motoguard.test', 'Staf Biasa', 'x', 'petugas')");
        $staffId = (int) self::pdo()->lastInsertId();
        $this->session->set('user_id', $staffId);
        self::assertSame(403, $this->api('GET', '/api/admin/locations')[0]);

        // Admin diizinkan, menerima Cache-Control: private, no-store, cabang + titik rumah, dan audit tercatat tanpa koordinat.
        self::pdo()->exec("INSERT INTO users (email, name, password_hash, role) VALUES ('adm1@motoguard.test', 'Admin Peta', 'x', 'admin')");
        $adminId = (int) self::pdo()->lastInsertId();
        $this->session->set('user_id', $adminId);

        $res = $this->app()->kernel()->handle(new \MotoGuard\Http\Request('GET', '/api/admin/locations', [], [], ['accept' => 'application/json']));
        self::assertSame(200, $res->status);
        self::assertSame('private, no-store', $res->headers['Cache-Control']);
        self::assertSame('no-cache', $res->headers['Pragma']);
        $body = $res->jsonBody();
        self::assertArrayHasKey('branch', $body);
        self::assertCount(1, $body['points']);
        self::assertSame('home', $body['points'][0]['location_type']);
        self::assertSame('map_pin', $body['points'][0]['source']);
        self::assertStringContainsString('bukan pelacakan motor real-time', strtolower((string) $body['notice']));

        // Audit log memuat aksi view_locations_map tanpa koordinat / alamat mentah.
        $auditRows = self::pdo()->query("SELECT action, reason FROM audit_logs WHERE action = 'view_locations_map'")->fetchAll();
        self::assertNotEmpty($auditRows);
        foreach ($auditRows as $a) {
            self::assertStringNotContainsString('-6.920001', (string) $a['reason']);
            self::assertStringNotContainsString('Mawar', (string) $a['reason']);
        }

        // Admin mengoreksi titik rumah → source = admin_pin, status = reviewed.
        [$patchSt, $patchBody] = $this->api('PATCH', '/api/admin/renters/1/home-location', [
            'lat' => -6.921,
            'lng' => 107.616,
            'verification_status' => 'reviewed',
            'reason' => 'Dikonfirmasi bersama penyewa saat serah terima',
        ]);
        self::assertSame(200, $patchSt);
        self::assertSame('admin_pin', $patchBody['source']);
        self::assertSame('reviewed', $patchBody['verification_status']);

        // Pastikan tidak ada penggunaan watchPosition() pada seluruh asset JS.
        foreach (glob(dirname(__DIR__, 2) . '/public/assets/js/*.js') ?: [] as $js) {
            self::assertStringNotContainsString('watchPosition', (string) file_get_contents($js), basename($js));
        }
    }
}
