<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Integration;

use MotoGuard\Http\Request;
use MotoGuard\Support\Seeder;

/**
 * Uji Task 5, 6, 7, 8:
 * - Dashboard & seluruh halaman admin bekerja bersih saat database kosong (zero-record empty states).
 * - Filtering server-side & paginasi konsisten di /penyewa, /armada, /sewa, /insiden dengan query params terjaga.
 * - Alur form publik /register mendukung konfirmasi sandi, alamat/lokasi opsional, consent privasi, dan penolakan duplikasi email.
 */
final class AdminFilteringAndEmptyStateTest extends DbTestCase
{
    public function testEmptyDashboardAndAdminPagesRenderCleanEmptyStates(): void
    {
        $this->login('admin');

        $home = $this->request('GET', '/');
        self::assertSame(200, $home->status);
        self::assertStringContainsString('Belum ada penyewa terdaftar.', $home->body);
        self::assertStringContainsString('Belum ada motor terdaftar.', $home->body);
        self::assertStringContainsString('Belum ada sewa aktif.', $home->body);
        self::assertStringContainsString('Tidak ada insiden terbuka.', $home->body);

        self::assertStringContainsString('Belum ada penyewa terdaftar.', $this->request('GET', '/penyewa')->body);
        self::assertStringContainsString('Belum ada motor terdaftar.', $this->request('GET', '/armada')->body);
        self::assertStringContainsString('Belum ada transaksi sewa.', $this->request('GET', '/sewa')->body);
        self::assertStringContainsString('Tidak ada insiden terbuka.', $this->request('GET', '/insiden')->body);
    }

    public function testServerSideFilteringAndPaginationPreserveQueryParams(): void
    {
        $this->login('admin');
        // Buat 18 unit agar paginasi (15 per halaman) memiliki 2 halaman.
        for ($i = 1; $i <= 18; ++$i) {
            $this->unit($i, $i <= 16 ? 'tersedia' : 'perawatan', 100000);
        }

        // Halaman 1 armada dengan filter status=tersedia → 15 item, link ke page=2 mempertahankan status=tersedia.
        $p1 = $this->app()->kernel()->handle(new Request('GET', '/armada', ['status' => 'tersedia', 'page' => '1']));
        self::assertSame(200, $p1->status);
        self::assertStringContainsString('Halaman 1 dari 2 (16 data)', $p1->body);
        self::assertStringContainsString('status=tersedia&amp;page=2', $p1->body);

        // Halaman 2 armada menampilkan unit ke-16.
        $p2 = $this->app()->kernel()->handle(new Request('GET', '/armada', ['status' => 'tersedia', 'page' => '2']));
        self::assertSame(200, $p2->status);
        self::assertStringContainsString('MTR-016', $p2->body);
        self::assertStringNotContainsString('MTR-001', $p2->body);

        // Filter perawatan hanya menampilkan 2 unit.
        $maint = $this->app()->kernel()->handle(new Request('GET', '/armada', ['status' => 'perawatan']));
        self::assertStringContainsString('MTR-017', $maint->body);
        self::assertStringNotContainsString('MTR-001', $maint->body);

        // Filter tanggal & status di /sewa dan status/search di /insiden berjalan bersih.
        self::assertSame(200, $this->app()->kernel()->handle(new Request('GET', '/sewa', ['status' => 'dipesan', 'from' => '2026-12-01', 'to' => '2026-12-31', 'q' => 'TRX']))->status);
        self::assertSame(200, $this->app()->kernel()->handle(new Request('GET', '/insiden', ['status' => 'semua', 'q' => 'telat']))->status);
    }

    public function testPublicRegistrationFormValidatesPasswordConfirmationConsentAndAddress(): void
    {
        $get = $this->request('GET', '/register');
        self::assertSame(200, $get->status);
        self::assertStringContainsString('name="password_confirmation"', $get->body);
        self::assertStringContainsString('name="consent_privacy"', $get->body);
        self::assertStringContainsString('geolocation=(self)', $get->headers['Permissions-Policy']);

        $csrf = $this->app()->csrf()->token();
        $nik = Seeder::syntheticNik('05', '1994-05-10', 'L', 88);

        // Konfirmasi sandi tidak cocok & tanpa consent → 422.
        $bad = $this->request('POST', '/register', [
            '_csrf' => $csrf,
            'name' => 'Raka Pratama',
            'email' => 'raka@motoguard.test',
            'phone' => '081290000088',
            'password' => 'SandiKuatSekali123',
            'password_confirmation' => 'Berbeda123456',
            'nik' => $nik,
            'birth_date' => '1994-05-10',
            'gender' => 'L',
            'address_street' => 'Jl. Cihampelas No. 5',
            'address_city' => 'Bandung',
        ]);
        self::assertSame(422, $bad->status);
        self::assertStringContainsString('Konfirmasi kata sandi tidak cocok', $bad->body);

        // Registrasi valid → 303 /customer, alamat terenkripsi & consent tercatat.
        $ok = $this->request('POST', '/register', [
            '_csrf' => $csrf,
            'name' => 'Raka Pratama',
            'email' => 'raka@motoguard.test',
            'phone' => '081290000088',
            'password' => 'SandiKuatSekali123',
            'password_confirmation' => 'SandiKuatSekali123',
            'nik' => $nik,
            'birth_date' => '1994-05-10',
            'gender' => 'L',
            'address_street' => 'Jl. Cihampelas No. 5',
            'address_city' => 'Bandung',
            'home_lat' => '-6.893100',
            'home_lng' => '107.605200',
            'home_source' => 'map_pin',
            'consent_privacy' => '1',
        ]);
        self::assertSame(303, $ok->status);
        self::assertSame('/customer', $ok->headers['Location']);
        self::assertSame(1, (int) self::pdo()->query("SELECT COUNT(*) FROM renter_locations WHERE location_type = 'home'")->fetchColumn());
        self::assertSame(2, (int) self::pdo()->query('SELECT COUNT(*) FROM consent_records')->fetchColumn());

        // Email duplikat ditolak 422.
        $this->api('POST', '/logout');
        $csrf2 = $this->app()->csrf()->token();
        $dup = $this->request('POST', '/register', [
            '_csrf' => $csrf2,
            'name' => 'Raka Lain',
            'email' => 'raka@motoguard.test',
            'phone' => '081290000089',
            'password' => 'SandiKuatSekali123',
            'password_confirmation' => 'SandiKuatSekali123',
            'nik' => Seeder::syntheticNik('05', '1994-05-10', 'L', 89),
            'birth_date' => '1994-05-10',
            'gender' => 'L',
            'address_street' => 'Jl. Dago No. 1',
            'address_city' => 'Bandung',
            'consent_privacy' => '1',
        ]);
        self::assertSame(422, $dup->status);
        self::assertStringContainsString('Email sudah terdaftar', $dup->body);
    }
}
