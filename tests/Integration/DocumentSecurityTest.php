<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Integration;

use MotoGuard\Auth\Auth;
use MotoGuard\Http\Request;
use MotoGuard\Support\Seeder;

/**
 * Uji keamanan dokumen privat:
 * - Hanya JPEG/PNG/WebP valid; tolak SVG/HTML/ekstensi ganda/MIME palsu/corrupt/oversized.
 * - Disimpan terenkripsi di luar webroot public/; bukan plaintext di disk; tamper gagal tertutup.
 * - Isolasi antar penyewa & petugas tanpa izin `view_documents`.
 * - Preview admin wajib re-auth terkini + Cache-Control: private, no-store + X-Content-Type-Options: nosniff + audit tanpa konten/path.
 */
final class DocumentSecurityTest extends DbTestCase
{
    private string $privateDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->privateDir = sys_get_temp_dir() . '/mg_priv_test_' . bin2hex(random_bytes(4));
        mkdir($this->privateDir, 0700, true);
        putenv('PRIVATE_STORAGE_DIR=' . $this->privateDir);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->privateDir . '/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($this->privateDir);
        parent::tearDown();
    }

    private function samplePng(): string
    {
        $im = imagecreatetruecolor(16, 16);
        \assert($im instanceof \GdImage);
        $col = imagecolorallocate($im, 10, 120, 200);
        \assert(is_int($col));
        imagefill($im, 0, 0, $col);
        ob_start();
        imagepng($im);

        return (string) ob_get_clean();
    }

    private function registerCustomer(string $email, string $name, int $serial, string $phone): int
    {
        [$st] = $this->api('POST', '/api/customer/register', [
            'email' => $email,
            'password' => 'SandiKuat123!',
            'name' => $name,
            'nik' => Seeder::syntheticNik('05', '1993-03-15', 'L', $serial),
            'birth_date' => '1993-03-15',
            'gender' => 'L',
            'phone' => $phone,
        ]);
        self::assertSame(201, $st);

        return (int) $this->session->get('user_id');
    }

    /** @return array{0: int, 1: mixed} */
    private function upload(string $docType, string $filename, string $bytes, bool $consent = true): array
    {
        $res = $this->app()->kernel()->handle(new Request(
            'POST',
            '/api/customer/documents',
            [],
            ['document_type' => $docType, 'consent' => $consent ? '1' : '0'],
            ['accept' => 'application/json', 'x-csrf-token' => $this->app()->csrf()->token()],
            [],
            '10.0.0.1',
            '',
            ['file' => ['name' => $filename, 'error' => UPLOAD_ERR_OK, 'content' => $bytes]],
        ));

        return [$res->status, $res->jsonBody()];
    }

    public function testValidImageIsReencodedEncryptedOutsideWebrootAndProtected(): void
    {
        $userA = $this->registerCustomer('docA@motoguard.test', 'Penyewa Doc A', 61, '081266660061');
        $png = $this->samplePng();

        // Tanpa consent ditolak.
        self::assertSame(422, $this->upload('ktp', 'ktp.png', $png, false)[0]);

        // Upload valid berhasil.
        [$st, $body] = $this->upload('ktp', 'ktp.png', $png, true);
        self::assertSame(201, $st);
        $docId = (int) $body['document']['id'];

        // File di disk berada di privateDir (di luar public/) dan terenkripsi (bukan PNG plaintext).
        $row = self::pdo()->query("SELECT * FROM renter_documents WHERE id = {$docId}")->fetch();
        $diskPath = $this->privateDir . '/' . $row['storage_key'];
        self::assertFileExists($diskPath);
        self::assertStringNotContainsString('/public/', $diskPath);
        $diskBytes = (string) file_get_contents($diskPath);
        self::assertStringNotContainsString("\x89PNG", $diskBytes);

        // Penyewa B tidak bisa membaca metadata dokumen milik A.
        $this->api('POST', '/logout');
        $this->registerCustomer('docB@motoguard.test', 'Penyewa Doc B', 62, '081266660062');
        self::assertSame(404, $this->api('GET', "/api/customer/documents/{$docId}")[0]);
        self::assertSame(403, $this->api('GET', "/api/admin/documents/{$docId}/content")[0]);

        // Petugas tanpa izin `view_documents` ditolak 403.
        self::pdo()->prepare("INSERT INTO users (email, name, password_hash, role) VALUES ('staf-nodoc@motoguard.test', 'Staf', ?, 'petugas')")
            ->execute([Auth::hash('SandiStaf123!')]);
        $staffId = (int) self::pdo()->lastInsertId();
        $this->session->set('user_id', $staffId);
        self::assertSame(403, $this->api('GET', '/api/admin/renters/1/documents')[0]);
        self::assertSame(403, $this->api('GET', "/api/admin/documents/{$docId}/content")[0]);

        // Admin login, tunggu > 10 menit (re-auth kadaluarsa) → akses konten dokumen ditolak REAUTH_REQUIRED.
        self::pdo()->prepare("INSERT INTO users (email, name, password_hash, role) VALUES ('adm-doc@motoguard.test', 'Admin Doc', ?, 'admin')")
            ->execute([Auth::hash('SandiAdmin123!')]);
        $this->api('POST', '/logout');
        [$loginSt] = $this->api('POST', '/login', ['email' => 'adm-doc@motoguard.test', 'password' => 'SandiAdmin123!']);
        self::assertSame(200, $loginSt);

        $this->clock->advance('+11 minutes');
        [$expiredSt, $expiredBody] = $this->api('GET', "/api/admin/documents/{$docId}/content");
        self::assertSame(403, $expiredSt);
        self::assertSame('REAUTH_REQUIRED', $expiredBody['error']['code']);

        // Re-auth dengan password benar → akses konten dokumen 200 dengan header aman & audit log.
        [$reSt] = $this->api('POST', '/api/auth/reauth', ['password' => 'SandiAdmin123!']);
        self::assertSame(200, $reSt);

        $res = $this->app()->kernel()->handle(new Request('GET', "/api/admin/documents/{$docId}/content"));
        self::assertSame(200, $res->status);
        self::assertSame('image/png', $res->headers['Content-Type']);
        self::assertSame('private, no-store', $res->headers['Cache-Control']);
        self::assertSame('nosniff', $res->headers['X-Content-Type-Options']);
        self::assertStringContainsString("doc-{$docId}.png", $res->headers['Content-Disposition']);
        self::assertStringStartsWith("\x89PNG", $res->body);

        // Audit log mencatat document_viewed tanpa path filesystem atau isi file.
        $audit = self::pdo()->query("SELECT action, reason FROM audit_logs WHERE action = 'document_viewed'")->fetch();
        self::assertIsArray($audit);
        self::assertStringNotContainsString((string) $row['storage_key'], (string) $audit['reason']);

        // Tamper ciphertext di disk → dekripsi gagal tertutup (503 CRYPTO_UNAVAILABLE).
        file_put_contents($diskPath, $diskBytes ^ str_repeat("\x01", strlen($diskBytes)));
        $tamperedRes = $this->app()->kernel()->handle(new Request('GET', "/api/admin/documents/{$docId}/content", [], [], ['accept' => 'application/json']));
        self::assertSame(503, $tamperedRes->status);
        self::assertSame('CRYPTO_UNAVAILABLE', $tamperedRes->jsonBody()['error']['code']);
        self::assertGreaterThan(0, $userA);
    }

    public function testMaliciousAndInvalidUploadsAreRejected(): void
    {
        $this->registerCustomer('docbad@motoguard.test', 'Penyewa Uji Upload', 63, '081266660063');
        $png = $this->samplePng();

        // SVG ditolak
        self::assertSame(422, $this->upload('ktp', 'img.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>')[0]);
        // HTML menyamar sebagai .jpg ditolak
        self::assertSame(422, $this->upload('ktp', 'fake.jpg', '<html><body>xss</body></html>')[0]);
        // Ekstensi ganda ditolak
        self::assertSame(422, $this->upload('ktp', 'shell.php.png', $png)[0]);
        // Gambar rusak dengan magic bytes PNG ditolak
        self::assertSame(422, $this->upload('ktp', 'broken.png', "\x89PNG\r\n\x1A\nnot-real-png-data")[0]);
        // Melebihi 5 MB ditolak
        self::assertSame(422, $this->upload('ktp', 'huge.png', str_repeat('A', 5 * 1024 * 1024 + 10))[0]);
    }
}
