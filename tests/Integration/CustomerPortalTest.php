<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Integration;

use MotoGuard\Domain\Nik;
use MotoGuard\Support\Seeder;

/**
 * Uji portal penyewa: registrasi atomik, IDOR / kepemilikan, pengajuan sewa,
 * verifikasi admin, dan katalog yang tidak membocorkan data penyewa lain.
 */
final class CustomerPortalTest extends DbTestCase
{
    private const KEY = 'abababababababababababababababababababababababababababababababab';

    /** @return array<string, mixed> */
    private function regPayload(string $email, string $name, string $birth, string $gender, int $serial, string $phone): array
    {
        return [
            'email' => $email,
            'password' => 'SandiKuat123!',
            'name' => $name,
            'nik' => Seeder::syntheticNik('05', $birth, $gender, $serial),
            'birth_date' => $birth,
            'gender' => $gender,
            'phone' => $phone,
            'sim_valid_until' => '2029-01-01',
        ];
    }

    public function testCustomerRegistrationIsAtomicAndStartsPendingReview(): void
    {
        $payload = $this->regPayload('budi@motoguard.test', 'Budi Santoso', '1993-06-15', 'L', 11, '081233330011');
        [$st, $body] = $this->api('POST', '/api/customer/register', $payload);
        self::assertSame(201, $st);
        self::assertSame('penyewa', $body['user']['role']);
        self::assertSame('menunggu_pemeriksaan', $body['renter']['verification']);

        $row = self::pdo()->query('SELECT * FROM renters')->fetch();
        self::assertSame('menunggu_verifikasi', $row['verification']);
        self::assertSame(Nik::hmac($payload['nik'], self::KEY), $row['nik_hmac']);
        self::assertStringNotContainsString(substr($payload['nik'], 4, 8), (string) $row['nik_masked']);

        $user = self::pdo()->query("SELECT * FROM users WHERE email = 'budi@motoguard.test'")->fetch();
        self::assertSame('penyewa', $user['role']);
        self::assertSame((int) $row['id'], (int) $user['renter_id']);

        // Dashboard & profil penyewa bisa dibuka langsung setelah daftar.
        $dash = $this->request('GET', '/customer');
        self::assertSame(200, $dash->status);
        self::assertStringContainsString('Budi Santoso', $dash->body);
        self::assertStringNotContainsString($payload['nik'], $dash->body);
    }

    public function testUnverifiedCustomerCannotSubmitRentalRequestUntilAdminApproves(): void
    {
        $this->unit(1, 'tersedia', 120000);
        [$st] = $this->api('POST', '/api/customer/register', $this->regPayload('ani@motoguard.test', 'Ani Lestari', '1996-02-20', 'P', 12, '081233330012'));
        self::assertSame(201, $st);

        $start = $this->clock->now()->modify('+2 hours')->setTimezone(new \DateTimeZone('Asia/Jakarta'))->format('Y-m-d\TH:i');
        $end = $this->clock->now()->modify('+26 hours')->setTimezone(new \DateTimeZone('Asia/Jakarta'))->format('Y-m-d\TH:i');

        // Belum lolos → ditolak 403.
        [$reqSt] = $this->api('POST', '/api/customer/rental-requests', ['unit_id' => 1, 'start' => $start, 'end' => $end]);
        self::assertSame(403, $reqSt);

        // Admin memverifikasi & menyetujui.
        $customerUserId = (int) $this->session->get('user_id');
        self::pdo()->exec("INSERT INTO users (email, name, password_hash, role) VALUES ('admin-uji@motoguard.test', 'Admin Uji', 'x', 'admin')");
        $adminId = (int) self::pdo()->lastInsertId();
        $this->session->set('user_id', $adminId);
        [$verSt, $verBody] = $this->api('POST', '/api/admin/renters/1/verify', [
            'decision' => 'lolos',
            'reason' => 'Identitas dan data telah diperiksa manual.',
        ]);
        self::assertSame(200, $verSt);
        self::assertSame('lolos', $verBody['verification']);

        // Kembali ke sesi penyewa → pengajuan berhasil, status dipesan, unit tetap tersedia!
        $this->session->set('user_id', $customerUserId);
        [$okSt, $okBody] = $this->api('POST', '/api/customer/rental-requests', [
            'unit_id' => 1,
            'start' => $start,
            'end' => $end,
            'note' => 'Ambil pukul 10 pagi',
        ]);
        self::assertSame(201, $okSt);
        self::assertSame('dipesan', $okBody['status']);
        self::assertSame('tersedia', self::pdo()->query('SELECT status FROM units WHERE id = 1')->fetchColumn());
    }

    public function testIdorProtectionBetweenTwoCustomers(): void
    {
        $this->unit(1, 'tersedia', 100000);
        $this->unit(2, 'tersedia', 120000);

        // Daftar Penyewa A
        [$stA] = $this->api('POST', '/api/customer/register', $this->regPayload('a@motoguard.test', 'Penyewa Alfa', '1991-01-10', 'L', 21, '081244440021'));
        self::assertSame(201, $stA);
        $userA = (int) $this->session->get('user_id');

        // Logout lalu daftar Penyewa B
        $this->api('POST', '/logout');
        [$stB] = $this->api('POST', '/api/customer/register', $this->regPayload('b@motoguard.test', 'Penyewa Beta', '1992-05-12', 'P', 22, '081244440022'));
        self::assertSame(201, $stB);
        $userB = (int) $this->session->get('user_id');

        // Loloskan keduanya agar bisa membuat pengajuan
        self::pdo()->exec("UPDATE renters SET verification = 'lolos'");

        // Penyewa A buat pengajuan sewa unit 1
        $this->session->set('user_id', $userA);
        $start = $this->clock->now()->modify('+3 hours')->setTimezone(new \DateTimeZone('Asia/Jakarta'))->format('Y-m-d\TH:i');
        $end = $this->clock->now()->modify('+27 hours')->setTimezone(new \DateTimeZone('Asia/Jakarta'))->format('Y-m-d\TH:i');
        [$reqSt, $reqBody] = $this->api('POST', '/api/customer/rental-requests', ['unit_id' => 1, 'start' => $start, 'end' => $end]);
        self::assertSame(201, $reqSt);
        $rentalA = (int) $reqBody['id'];

        // Penyewa B mencoba:
        // 1) Mengubah profil dengan menyisipkan renter_id=1 & verification=lolos & blacklisted=0
        $this->session->set('user_id', $userB);
        [$upSt, $upBody] = $this->api('PATCH', '/api/customer/profile', [
            'renter_id' => 1,
            'name' => 'Penyewa Beta Baru',
            'verification' => 'ditolak',
            'blacklisted' => 1,
        ]);
        self::assertSame(200, $upSt);
        self::assertSame('PNY-002', $upBody['profile']['code']);
        // Nama Penyewa A tidak berubah dan tidak tersimpan plaintext di kolom legacy renters.name!
        self::assertNull(self::pdo()->query('SELECT name FROM renters WHERE id = 1')->fetchColumn());
        $privA = $this->app()->privateData()->find(1);
        self::assertSame('Penyewa Alfa', $privA['full_name'] ?? null);

        // 2) Melihat riwayat sewa: hanya milik B (kosong), tidak boleh memuat milik A
        [$listSt, $listBody] = $this->api('GET', '/api/customer/rentals?renter_id=1');
        self::assertSame(200, $listSt);
        self::assertSame([], $listBody['rentals']);

        // 3) Membatalkan pengajuan milik A → ditolak 404
        [$cancelSt] = $this->api('POST', "/api/customer/rentals/{$rentalA}/cancel");
        self::assertSame(404, $cancelSt);
        self::assertSame('dipesan', self::pdo()->query("SELECT status FROM rentals WHERE id = {$rentalA}")->fetchColumn());

        // 4) Katalog motor untuk B pada jadwal unit 1 tidak membocorkan nama/kode Penyewa A
        [$catSt, $catBody] = $this->api('GET', '/api/customer/units?start=' . urlencode($start) . '&end=' . urlencode($end));
        self::assertSame(200, $catSt);
        $rawJson = json_encode($catBody);
        self::assertIsString($rawJson);
        self::assertStringNotContainsString('Penyewa Alfa', $rawJson);
        self::assertStringNotContainsString('PNY-001', $rawJson);
        self::assertFalse($catBody['units'][0]['available']);
        self::assertTrue($catBody['units'][1]['available']);
    }

    public function testLoginRedirectsByRole(): void
    {
        $this->api('POST', '/api/customer/register', $this->regPayload('c@motoguard.test', 'Citra Dewi', '1997-08-17', 'P', 31, '081277770031'));
        $this->api('POST', '/logout');

        $csrf = $this->app()->csrf()->token();
        $res = $this->request('POST', '/login', [
            'email' => 'c@motoguard.test',
            'password' => 'SandiKuat123!',
            '_csrf' => $csrf,
        ]);
        self::assertSame(303, $res->status);
        self::assertSame('/customer', $res->headers['Location']);
    }
}
