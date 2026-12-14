<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Integration;

/** Verifikasi penghapusan modul Rekap Keuangan dari rute & navigasi produk. */
final class RekapTest extends DbTestCase
{
    public function testFinancialReportingRoutesAreRemoved(): void
    {
        $this->login('admin');
        self::assertSame(404, $this->request('GET', '/rekap')->status);
        self::assertSame(404, $this->api('GET', '/api/rekap?p=30')[0]);

        // Pastikan menu Rekap tidak muncul pada navigasi halaman dashboard.
        $home = $this->request('GET', '/');
        self::assertSame(200, $home->status);
        self::assertStringNotContainsString('/rekap', $home->body);
    }
}
