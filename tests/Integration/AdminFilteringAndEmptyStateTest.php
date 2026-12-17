<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Integration;

use MotoGuard\Http\Request;

/**
 * Uji Task 5, 6, 7, 8:
 * - Dashboard & seluruh halaman admin bekerja bersih saat database kosong (zero-record empty states).
 * - Filtering server-side & paginasi konsisten di /penyewa, /armada, /sewa, /insiden dengan query params terjaga.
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
}
