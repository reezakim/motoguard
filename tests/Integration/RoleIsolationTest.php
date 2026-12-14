<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Integration;

use MotoGuard\Auth\Auth;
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

    private function createCustomer(string $email, string $code, int $serial): int
    {
        $nik = Seeder::syntheticNik('01', '1994-04-10', 'L', $serial);
        $phone = sprintf('081255550%03d', $serial);
        $db = self::pdo();
        $db->prepare(
            "INSERT INTO renters (code, name, nik_hmac, nik_masked, phone_hmac, phone_masked, gender, birth_date, verification)
             VALUES (?, ?, ?, ?, ?, ?, 'L', '1994-04-10', 'lolos')",
        )->execute([$code, 'Penyewa ' . $code, Nik::hmac($nik, self::KEY), Nik::mask($nik), Phone::hmac($phone, self::KEY), Phone::mask($phone)]);
        $renterId = (int) $db->lastInsertId();
        $db->prepare("INSERT INTO users (email, name, password_hash, role, renter_id) VALUES (?, ?, ?, 'penyewa', ?)")
            ->execute([$email, 'Penyewa ' . $code, Auth::hash('sandi-penyewa-kuat'), $renterId]);

        return (int) $db->lastInsertId();
    }

    public function testCustomerIsDeniedAllAdminRoutesAndApis(): void
    {
        $userId = $this->createCustomer('p1@motoguard.test', 'PNY-001', 1);
        $this->session->set('user_id', $userId);

        $adminPages = ['/', '/admin', '/penyewa', '/armada', '/sewa', '/insiden', '/ketersediaan', '/tentang'];
        foreach ($adminPages as $p) {
            $res = $this->request('GET', $p);
            self::assertSame(403, $res->status, "Penyewa harus ditolak (403) pada GET {$p}");
        }

        $adminGets = ['/api/units', '/api/rentals', '/api/alerts', '/api/availability', '/api/admin/renters', '/api/admin/renters/1'];
        foreach ($adminGets as $p) {
            [$st] = $this->api('GET', $p);
            self::assertSame(403, $st, "Penyewa harus ditolak (403) pada GET {$p}");
        }

        $adminPosts = [
            ['/api/units', ['code' => 'MTR-999', 'plate' => 'D 9999 XX', 'model' => 'Test', 'daily_rate' => '100000']],
            ['/api/renters', ['name' => 'Hacker']],
            ['/api/renters/1/approve', ['reason' => 'coba-coba']],
            ['/api/renters/1/verify', ['decision' => 'lolos', 'reason' => 'coba-coba']],
            ['/api/renters/1/blacklist', ['on' => true, 'reason' => 'coba-coba']],
            ['/api/rentals', ['unit_id' => 1, 'renter_id' => 1]],
            ['/api/rentals/1/activate', []],
        ];
        foreach ($adminPosts as [$p, $body]) {
            [$st] = $this->api('POST', $p, $body);
            self::assertSame(403, $st, "Penyewa harus ditolak (403) pada POST {$p}");
        }
    }

    public function testAdminAndStaffCannotOpenCustomerPortal(): void
    {
        foreach (['admin', 'petugas'] as $role) {
            $this->setUp();
            $this->login($role);
            self::assertSame(403, $this->request('GET', '/customer')->status, "{$role} harus ditolak di /customer");
            self::assertSame(403, $this->api('GET', '/api/customer/profile')[0], "{$role} harus ditolak di /api/customer/profile");
            self::assertSame(403, $this->api('GET', '/api/customer/rentals')[0], "{$role} harus ditolak di /api/customer/rentals");
            self::assertSame(403, $this->api('POST', '/api/customer/rental-requests', ['unit_id' => 1])[0]);
        }
    }

    public function testPetugasWithoutBlacklistPermissionIsDenied(): void
    {
        $this->createCustomer('p1@motoguard.test', 'PNY-001', 1);
        $this->login('petugas');
        [$st] = $this->api('POST', '/api/renters/1/blacklist', ['on' => true, 'reason' => 'Pelanggaran berat']);
        self::assertSame(403, $st);

        // Admin tetap diizinkan.
        self::pdo()->exec("UPDATE users SET role = 'admin' WHERE id = 1");
        [$stAdmin] = $this->api('POST', '/api/renters/1/blacklist', ['on' => true, 'reason' => 'Pelanggaran berat']);
        self::assertSame(200, $stAdmin);
    }

    public function testAnonymousCannotAccessCustomerPortal(): void
    {
        $res = $this->request('GET', '/customer');
        self::assertSame(303, $res->status);
        self::assertSame('/login', $res->headers['Location']);

        [$st] = $this->api('GET', '/api/customer/profile');
        self::assertSame(401, $st);
    }
}
