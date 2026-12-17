<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Integration;

use MotoGuard\Support\Seeder;

/**
 * Uji Phase 2: lokasi pendaftaran one-shot, titik rumah, consent, enkripsi di DB,
 * isolasi role/permission pada /api/admin/locations, Cache-Control, audit tanpa PII,
 * dan Permissions-Policy selektif.
 */
final class LocationPrivacyTest extends DbTestCase
{
    private function registerCustomer(string $email, string $name, string $birth, string $gender, int $serial, string $phone): int
    {
        [$st] = $this->api('POST', '/api/customer/register', [
            'email' => $email,
            'password' => 'SandiKuat123!',
            'name' => $name,
            'nik' => Seeder::syntheticNik('05', $birth, $gender, $serial),
            'birth_date' => $birth,
            'gender' => $gender,
            'phone' => $phone,
        ]);
        self::assertSame(201, $st);

        return (int) $this->session->get('user_id');
    }

    public function testRegistrationAndHomeLocationAreEncryptedAndConsented(): void
    {
        $custId = $this->registerCustomer('loc1@motoguard.test', 'Rudi Hartono', '1991-04-12', 'L', 41, '081288880041');

        // Tanpa consent ditolak 422.
        [$badSt] = $this->api('POST', '/api/customer/locations/registration', [
            'consent' => false,
            'source' => 'browser_gps',
            'lat' => -6.901234,
            'lng' => 107.621234,
        ]);
        self::assertSame(422, $badSt);

        // Simpan lokasi pendaftaran valid.
        [$regSt, $regBody] = $this->api('POST', '/api/customer/locations/registration', [
            'consent' => true,
            'source' => 'browser_gps',
            'lat' => -6.901234,
            'lng' => 107.621234,
            'accuracy_m' => 18.5,
            'captured_at' => '2026-12-10T08:00:00Z',
        ]);
        self::assertSame(201, $regSt);
        self::assertSame('unverified', $regBody['verification_status']);

        // Immutable bagi penyewa: kirim ulang lokasi pendaftaran → 409.
        [$dupSt] = $this->api('POST', '/api/customer/locations/registration', [
            'consent' => true,
            'source' => 'map_pin',
            'lat' => -6.91,
            'lng' => 107.63,
        ]);
        self::assertSame(409, $dupSt);

        // Simpan titik rumah + alamat (wajib consent + home_declaration).
        [$homeSt] = $this->api('POST', '/api/customer/locations/home', [
            'consent' => true,
            'home_declaration' => true,
            'source' => 'map_pin',
            'lat' => -6.914567,
            'lng' => 107.609876,
            'street' => 'Jl. Rahasia Domisili No. 88',
            'city' => 'Bandung',
            'province' => 'Jawa Barat',
        ]);
        self::assertSame(201, $homeSt);

        // Verifikasi ciphertext di DB tidak mengandung plaintext alamat atau koordinat!
        $rows = self::pdo()->query('SELECT payload_ciphertext FROM renter_locations')->fetchAll(\PDO::FETCH_COLUMN);
        self::assertCount(2, $rows);
        foreach ($rows as $blob) {
            self::assertStringNotContainsString('Rahasia Domisili', (string) $blob);
            self::assertStringNotContainsString('-6.901234', (string) $blob);
            self::assertStringNotContainsString('-6.914567', (string) $blob);
        }

        // Consent tercatat terpisah untuk identitas/privasi, registration_location, dan home_location.
        $consents = self::pdo()->query('SELECT consent_type FROM consent_records ORDER BY id')->fetchAll(\PDO::FETCH_COLUMN);
        self::assertSame(['identity_documents', 'registration_location', 'home_location'], $consents);

        // Update titik rumah membuat versi baru (versi lama is_current = 0).
        [$updSt] = $this->api('POST', '/api/customer/locations/home', [
            'consent' => true,
            'home_declaration' => true,
            'source' => 'browser_gps_at_home',
            'lat' => -6.915000,
            'lng' => 107.610000,
            'street' => 'Jl. Domisili Baru No. 99',
            'city' => 'Bandung',
        ]);
        self::assertSame(201, $updSt);
        self::assertSame(1, (int) self::pdo()->query("SELECT COUNT(*) FROM renter_locations WHERE location_type = 'home' AND is_current = 1")->fetchColumn());
        self::assertSame(2, (int) self::pdo()->query("SELECT COUNT(*) FROM renter_locations WHERE location_type = 'home'")->fetchColumn());

        // Permissions-Policy membuka geolocation=(self) hanya pada /customer/profil.
        $this->session->set('user_id', $custId);
        $profRes = $this->request('GET', '/customer/profil');
        self::assertSame(200, $profRes->status);
        self::assertStringContainsString('geolocation=(self)', $profRes->headers['Permissions-Policy']);
        $dashRes = $this->request('GET', '/customer');
        self::assertStringContainsString('geolocation=()', $dashRes->headers['Permissions-Policy']);
    }

    public function testAdminLocationMapEnforcesPermissionsCacheHeadersAndAuditWithoutPii(): void
    {
        $custId = $this->registerCustomer('loc2@motoguard.test', 'Dewi Anggraini', '1994-09-21', 'P', 42, '081288880042');
        $this->api('POST', '/api/customer/locations/home', [
            'consent' => true,
            'home_declaration' => true,
            'source' => 'map_pin',
            'lat' => -6.920001,
            'lng' => 107.615002,
            'street' => 'Jl. Mawar No. 7',
            'city' => 'Bandung',
        ]);

        // Penyewa ditolak 403 pada /api/admin/locations dan /lokasi.
        self::assertSame(403, $this->api('GET', '/api/admin/locations')[0]);
        self::assertSame(403, $this->request('GET', '/lokasi')->status);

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
        self::assertGreaterThan(0, $custId);
    }
}
