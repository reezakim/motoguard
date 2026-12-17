<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Integration;

use MotoGuard\Auth\Auth;
use MotoGuard\Http\HttpException;
use MotoGuard\Http\Request;
use MotoGuard\Repo\DocumentRepo;
use MotoGuard\Security\DocumentStorage;
use MotoGuard\Support\DocumentIntake;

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

    private function renter(string $code): int
    {
        self::pdo()->prepare(
            "INSERT INTO renters (code, name, nik_hmac, nik_masked, phone_hmac, phone_masked, gender, birth_date, verification)
             VALUES (?, 'Penyewa Uji', ?, '3273********0001', ?, '0812****0001', 'L', '1993-03-15', 'lolos')",
        )->execute([$code, hash('sha256', 'nik' . $code), hash('sha256', 'hp' . $code)]);

        return (int) self::pdo()->lastInsertId();
    }

    /** @return array{0: int, 1: array<string, mixed>|null} */
    private function upload(int $renterId, string $filename, string $bytes): array
    {
        $intake = new DocumentIntake(new DocumentRepo(self::pdo(), $this->clock, new DocumentStorage()));
        try {
            return [201, $intake->accept($renterId, 'ktp', ['name' => $filename, 'error' => UPLOAD_ERR_OK, 'content' => $bytes])];
        } catch (HttpException $e) {
            return [$e->status, null];
        }
    }

    public function testValidImageIsReencodedEncryptedOutsideWebrootAndProtected(): void
    {
        $png = $this->samplePng();

        [$st, $meta] = $this->upload($this->renter('PNY-001'), 'ktp.png', $png);
        self::assertSame(201, $st);
        $docId = (int) $meta['id'];

        // File di disk berada di privateDir (di luar public/) dan terenkripsi (bukan PNG plaintext).
        $row = self::pdo()->query("SELECT * FROM renter_documents WHERE id = {$docId}")->fetch();
        $diskPath = $this->privateDir . '/' . $row['storage_key'];
        self::assertFileExists($diskPath);
        self::assertStringNotContainsString('/public/', $diskPath);
        $diskBytes = (string) file_get_contents($diskPath);
        self::assertStringNotContainsString("\x89PNG", $diskBytes);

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
    }

    public function testMaliciousAndInvalidUploadsAreRejected(): void
    {
        $renterId = $this->renter('PNY-009');
        $png = $this->samplePng();

        // SVG ditolak
        self::assertSame(422, $this->upload($renterId, 'img.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>')[0]);
        // HTML menyamar sebagai .jpg ditolak
        self::assertSame(422, $this->upload($renterId, 'fake.jpg', '<html><body>xss</body></html>')[0]);
        // Ekstensi ganda ditolak
        self::assertSame(422, $this->upload($renterId, 'shell.php.png', $png)[0]);
        // Gambar rusak dengan magic bytes PNG ditolak
        self::assertSame(422, $this->upload($renterId, 'broken.png', "\x89PNG\r\n\x1A\nnot-real-png-data")[0]);
        // Melebihi 5 MB ditolak
        self::assertSame(422, $this->upload($renterId, 'huge.png', str_repeat('A', 5 * 1024 * 1024 + 10))[0]);
    }

    /**
     * Unggah lewat endpoint admin, seperti form multipart.
     *
     * @param array<string, string> $fields
     */
    private function postDocument(int $renterId, array $fields, string $filename, string $bytes): \MotoGuard\Http\Response
    {
        return $this->app()->kernel()->handle(new Request('POST', "/api/admin/renters/{$renterId}/documents", [], $fields, [
            'accept' => 'application/json', 'x-csrf-token' => $this->app()->csrf()->token(),
        ], [], '10.0.0.1', '', ['file' => ['name' => $filename, 'error' => UPLOAD_ERR_OK, 'content' => $bytes]]));
    }

    private function stored(int $docId): string
    {
        $doc = (new DocumentRepo(self::pdo(), $this->clock, new DocumentStorage()))->readDecrypted($docId);
        self::assertNotNull($doc);

        return $doc['bytes'];
    }

    public function testAdminUploadsKkAndLabelledOtherDocument(): void
    {
        $this->login();
        $id = $this->renter('PNY-001');

        self::assertSame(201, $this->postDocument($id, ['document_type' => 'kk'], 'kk.png', $this->samplePng())->status);
        self::assertSame(201, $this->postDocument($id, ['document_type' => 'lainnya', 'label' => 'Kartu mahasiswa'], 'ktm.png', $this->samplePng())->status);

        [, $list] = $this->api('GET', "/api/admin/renters/{$id}/documents");
        self::assertSame([['lainnya', 'Kartu mahasiswa'], ['kk', null]], array_map(
            static fn(array $d): array => [$d['document_type'], $d['label']],
            $list['documents'],
        ));
        self::assertSame(2, (int) self::pdo()->query("SELECT COUNT(*) FROM audit_logs WHERE action = 'document_uploaded'")->fetchColumn());
        self::assertSame(404, $this->postDocument(999, ['document_type' => 'kk'], 'kk.png', $this->samplePng())->status);
    }

    public function testPdfIsAcceptedByMagicBytesOnly(): void
    {
        $this->login();
        $id = $this->renter('PNY-001');
        $pdf = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n";

        $res = $this->postDocument($id, ['document_type' => 'kk'], 'kk.pdf', $pdf);
        self::assertSame(201, $res->status);
        $docId = (int) $res->jsonBody()['document']['id'];
        self::assertSame($pdf, $this->stored($docId));
        $content = $this->request('GET', "/api/admin/documents/{$docId}/content");
        self::assertSame('application/pdf', $content->headers['Content-Type']);
        self::assertStringContainsString('.pdf"', $content->headers['Content-Disposition']);

        self::assertSame(422, $this->postDocument($id, ['document_type' => 'kk'], 'kk.pdf', '<html><script>alert(1)</script>')->status);
        self::assertSame(422, $this->postDocument($id, ['document_type' => 'kk'], 'kk.pdf', $this->samplePng())->status);
    }

    public function testOversizedAndWrongTypeAreRejected(): void
    {
        $this->login();
        $id = $this->renter('PNY-001');
        $big = str_repeat('0', 5 * 1024 * 1024 + 1);

        self::assertSame(422, $this->postDocument($id, ['document_type' => 'ktp'], 'ktp.png', $this->samplePng() . $big)->status);
        self::assertSame(422, $this->postDocument($id, ['document_type' => 'ktp'], 'ktp.pdf', '%PDF-1.4' . $big)->status);
        self::assertSame(422, $this->postDocument($id, ['document_type' => 'ktp'], 'ktp.exe', 'MZ')->status);
        self::assertSame(422, $this->postDocument($id, ['document_type' => 'ijazah'], 'a.png', $this->samplePng())->status);
        self::assertSame(0, (int) self::pdo()->query('SELECT COUNT(*) FROM renter_documents')->fetchColumn());
    }

    public function testPhotoIsStoredWithoutExif(): void
    {
        $this->login();
        $id = $this->renter('PNY-001');
        $im = imagecreatetruecolor(16, 16);
        \assert($im instanceof \GdImage);
        ob_start();
        imagejpeg($im);
        $jpeg = (string) ob_get_clean();
        // Segmen APP1 Exif tiruan (mis. koordinat GPS dari kamera HP) disisipkan setelah SOI.
        $exif = "Exif\0\0GPS-RAHASIA-6.9147S";
        $withExif = substr($jpeg, 0, 2) . "\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif . substr($jpeg, 2);
        self::assertStringContainsString('GPS-RAHASIA', $withExif);

        $res = $this->postDocument($id, ['document_type' => 'ktp'], 'ktp.jpg', $withExif);
        self::assertSame(201, $res->status);
        $bytes = $this->stored((int) $res->jsonBody()['document']['id']);
        self::assertStringNotContainsString('Exif', $bytes);
        self::assertStringNotContainsString('GPS-RAHASIA', $bytes);
    }

    public function testOnlyAdminDeletesAndDeletionIsSoftAndAudited(): void
    {
        self::pdo()->exec("INSERT INTO users (id, email, name, password_hash, role, permissions) VALUES (2, 't@motoguard.test', 'Teller', 'x', 'petugas', '[\"view_documents\"]')");
        $this->login();
        $id = $this->renter('PNY-001');
        $docId = (int) $this->postDocument($id, ['document_type' => 'sim_c'], 'sim.png', $this->samplePng())->jsonBody()['document']['id'];

        $this->session->set('user_id', 2);
        self::assertSame(403, $this->api('POST', "/api/admin/documents/{$docId}/delete")[0]);

        $this->session->set('user_id', 1);
        self::assertSame(200, $this->api('POST', "/api/admin/documents/{$docId}/delete")[0]);
        self::assertSame([], $this->api('GET', "/api/admin/renters/{$id}/documents")[1]['documents']);
        self::assertSame(404, $this->request('GET', "/api/admin/documents/{$docId}/content")->status);
        self::assertSame('deleted', self::pdo()->query("SELECT status FROM renter_documents WHERE id = {$docId}")->fetchColumn());
        self::assertSame(1, (int) self::pdo()->query("SELECT COUNT(*) FROM audit_logs WHERE action = 'document_deleted'")->fetchColumn());
    }

    public function testPetugasWithoutDocumentPermissionCannotUpload(): void
    {
        $id = $this->renter('PNY-001');
        $this->login('petugas');
        self::assertSame(403, $this->postDocument($id, ['document_type' => 'ktp'], 'ktp.png', $this->samplePng())->status);
    }

    public function testReauthStatusReportsFreshness(): void
    {
        $this->login();
        self::assertSame([200, ['fresh' => true]], $this->api('GET', '/api/auth/reauth'));
        $this->session->set('reauth_at', $this->clock->now()->getTimestamp() - 601);
        self::assertSame([200, ['fresh' => false]], $this->api('GET', '/api/auth/reauth'));
    }
}
