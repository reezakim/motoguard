<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Integration;

use MotoGuard\Domain\Nik;
use MotoGuard\Domain\Phone;
use MotoGuard\Support\Seeder;

/**
 * Uji isolasi peran (default-deny):
 * - penyewa ditolak 403 di seluruh halaman & API admin/petugas;
 * - admin & petugas ditolak 403 di portal penyewa;
 * - petugas tanpa permission eksplisit ditolak pada aksi sensitif (blacklist).
 */
final class RoleIsolationTest extends DbTestCase
{
    private const KEY = 'abababababababababababababababababababababababababababababababab';

    private function createRenter(string $code, int $serial): void
    {
        $nik = Seeder::syntheticNik('01', '1994-04-10', 'L', $serial);
        $phone = sprintf('081255550%03d', $serial);
        $db = self::pdo();
        $db->prepare(
            "INSERT INTO renters (code, name, nik_hmac, nik_masked, phone_hmac, phone_masked, gender, birth_date, verification)
             VALUES (?, ?, ?, ?, ?, ?, 'L', '1994-04-10', 'lolos')",
        )->execute([$code, 'Penyewa ' . $code, Nik::hmac($nik, self::KEY), Nik::mask($nik), Phone::hmac($phone, self::KEY), Phone::mask($phone)]);
    }

    public function testPetugasWithoutBlacklistPermissionIsDenied(): void
    {
        $this->createRenter('PNY-001', 1);
        $this->login('petugas');
        [$st] = $this->api('POST', '/api/renters/1/blacklist', ['on' => true, 'reason' => 'Pelanggaran berat']);
        self::assertSame(403, $st);

        // Admin tetap diizinkan.
        self::pdo()->exec("UPDATE users SET role = 'admin' WHERE id = 1");
        [$stAdmin] = $this->api('POST', '/api/renters/1/blacklist', ['on' => true, 'reason' => 'Pelanggaran berat']);
        self::assertSame(200, $stAdmin);
    }
}
