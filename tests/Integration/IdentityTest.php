<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Integration;

use MotoGuard\Auth\Auth;
use MotoGuard\Domain\Nik;
use MotoGuard\Domain\Phone;
use MotoGuard\Http\Request;
use MotoGuard\Repo\RenterPrivateDataRepo;
use MotoGuard\Security\MfaService;
use MotoGuard\Support\Seeder;
use OTPHP\TOTP;

/** S7: NIK/KK terbaca admin — terenkripsi di DB, masked di layar, dibuka lewat reveal yang diaudit. */
final class IdentityTest extends DbTestCase
{
    public function testMigration011AddsKkHmacAndDocumentTypes(): void
    {
        $columns = fn(string $table): array => array_column(self::pdo()->query("SHOW COLUMNS FROM {$table}")->fetchAll(), 'Type', 'Field');

        self::assertSame('char(64)', $columns('renters')['kk_hmac'] ?? null);
        $docs = $columns('renter_documents');
        self::assertSame("enum('ktp','kk','sim_c','selfie','lainnya')", $docs['document_type']);
        self::assertSame('varchar(80)', $docs['label'] ?? null);
    }

    private const APP_KEY = 'abababababababababababababababababababababababababababababababab';
    private const KK = '3273051207090042';

    /** NIK sintetis valid: perempuan lahir 22-07-1995. */
    private function nik(int $serial = 77): string
    {
        return Seeder::syntheticNik('05', '1995-07-22', 'P', $serial);
    }

    /**
     * @param array<string, mixed> $over
     *
     * @return array<string, mixed>
     */
    private function form(array $over = []): array
    {
        return $over + ['name' => 'Euis Komariah', 'nik' => $this->nik(), 'kk' => self::KK, 'birth_date' => '1995-07-22', 'gender' => 'P',
            'phone' => '0812 9988 7766', 'selfie' => true, 'address_ktp' => 'Jalan Contoh No. 7', 'rt_rw' => '003/008',
            'kel_desa' => 'Sukasari', 'kecamatan' => 'Sukasari', 'religion' => 'Islam', 'occupation' => 'Guru'];
    }

    /** Penyewa sebelum S7: NIK hanya berupa HMAC + tersamar, tanpa payload berisi NIK. */
    private function legacyRenter(): int
    {
        self::pdo()->prepare(
            "INSERT INTO renters (code, name, nik_hmac, nik_masked, phone_hmac, phone_masked, gender, birth_date, verification)
             VALUES ('PNY-001', 'Penyewa Lama', ?, '3273********0077', ?, '0812****0001', 'P', '1995-07-22', 'lolos')",
        )->execute([Nik::hmac($this->nik(), self::APP_KEY), Phone::hmac('081200000001', self::APP_KEY)]);

        return (int) self::pdo()->lastInsertId();
    }

    private function privateData(): RenterPrivateDataRepo
    {
        return new RenterPrivateDataRepo(self::pdo(), $this->clock, self::APP_KEY);
    }

    private function page(string $path): string
    {
        [$p, $qs] = array_pad(explode('?', $path, 2), 2, '');
        parse_str($qs, $query);
        $res = $this->app()->kernel()->handle(new Request('GET', $p, $query, [], []));
        self::assertSame(200, $res->status, $path);

        return $res->body;
    }

    private function assertNowhereInDb(string $secret): void
    {
        foreach (self::pdo()->query('SHOW TABLES')->fetchAll(\PDO::FETCH_COLUMN) as $table) {
            $dump = serialize(self::pdo()->query("SELECT * FROM `{$table}`")->fetchAll());
            self::assertStringNotContainsString($secret, $dump, "polos di tabel {$table}");
        }
    }

    public function testIdentityIsStoredEncryptedAndReadableThroughRepo(): void
    {
        $this->login();
        [$st, $body] = $this->api('POST', '/api/renters', $this->form());
        self::assertSame(201, $st);

        $payload = $this->privateData()->find($body['id']);
        self::assertSame($this->nik(), $payload['nik']);
        self::assertSame(self::KK, $payload['kk']);
        self::assertSame('Jalan Contoh No. 7', $payload['address_ktp']);
        self::assertSame(['003/008', 'Sukasari', 'Sukasari', 'Islam', 'Guru'], [
            $payload['rt_rw'], $payload['kel_desa'], $payload['kecamatan'], $payload['religion'], $payload['occupation'],
        ]);
        self::assertSame(64, strlen((string) self::pdo()->query('SELECT kk_hmac FROM renters')->fetchColumn()));
        $this->assertNowhereInDb($this->nik());
        $this->assertNowhereInDb(self::KK);
    }

    public function testKkIsOptionalButMustBeSixteenDigits(): void
    {
        $this->login();
        [$st, $body] = $this->api('POST', '/api/renters', $this->form(['kk' => '32730512']));
        self::assertSame(422, $st);
        self::assertSame('Nomor KK harus 16 digit, sekarang 8.', $body['error']['fields']['kk']);

        self::assertSame(201, $this->api('POST', '/api/renters', $this->form(['kk' => '']))[0]);
        self::assertNull(self::pdo()->query('SELECT kk_hmac FROM renters')->fetchColumn());
    }

    public function testDuplicateNikIsRejectedWithLinkTarget(): void
    {
        $this->login();
        [, $first] = $this->api('POST', '/api/renters', $this->form());

        $second = $this->form(['name' => 'Orang Lain', 'phone' => '0813 0000 0009']);
        [, $check] = $this->api('POST', '/api/renters/check', $second);
        self::assertSame('ditolak', $check['result']);
        self::assertSame(['id' => $first['id'], 'code' => 'PNY-001', 'name' => 'Euis Komariah', 'blacklisted' => false], $check['duplicate']);

        [$st, $body] = $this->api('POST', '/api/renters', $second);
        self::assertSame(422, $st);
        self::assertStringContainsString('PNY-001', $body['error']['fields']['nik']);
        self::assertSame(1, (int) self::pdo()->query('SELECT COUNT(*) FROM renters')->fetchColumn());
    }

    public function testListAndDetailNeverExposeNumbers(): void
    {
        $this->login();
        [, $made] = $this->api('POST', '/api/renters', $this->form());

        [, $list] = $this->api('GET', '/api/admin/renters');
        [, $detail] = $this->api('GET', "/api/admin/renters/{$made['id']}");
        $html = $this->page('/penyewa') . $this->page("/penyewa?id={$made['id']}");

        foreach ([json_encode($list), json_encode($detail), $html] as $out) {
            self::assertStringNotContainsString($this->nik(), (string) $out);
            self::assertStringNotContainsString(self::KK, (string) $out);
        }
        self::assertStringNotContainsString('address_ktp', (string) json_encode($list));
        self::assertArrayNotHasKey('kk_hmac', $detail['renter']);
        self::assertSame('3273********0042', $detail['renter']['kk_masked']);
        self::assertStringContainsString('3273********0042', $html);
        self::assertStringContainsString('Jalan Contoh No. 7', $html);
    }

    public function testLegacyRenterIsFlaggedUntilNikIsRetyped(): void
    {
        $this->login();
        $id = $this->legacyRenter();

        [, $list] = $this->api('GET', '/api/admin/renters');
        self::assertTrue($list['renters'][0]['nik_needs_refill']);
        self::assertStringContainsString('NIK perlu diisi ulang', $this->page('/penyewa'));

        [$st] = $this->api('POST', "/api/admin/renters/{$id}/identity", ['nik' => $this->nik(), 'kk' => self::KK, 'kecamatan' => 'Coblong']);
        self::assertSame(200, $st);
        $payload = $this->privateData()->find($id);
        self::assertSame($this->nik(), $payload['nik']);
        self::assertSame('Penyewa Lama', $payload['full_name']);
        self::assertStringNotContainsString('NIK perlu diisi ulang', $this->page('/penyewa'));
        $this->assertNowhereInDb($this->nik());
        $this->assertNowhereInDb(self::KK);
    }

    public function testIdentityUpdateKeepsBlankNumbersAndValidates(): void
    {
        $this->login();
        [, $a] = $this->api('POST', '/api/renters', $this->form());
        [, $b] = $this->api('POST', '/api/renters', $this->form(['nik' => $this->nik(88), 'phone' => '0813 0000 0009']));

        self::assertSame(200, $this->api('POST', "/api/admin/renters/{$a['id']}/identity", ['nik' => '', 'kk' => '', 'address_ktp' => 'Jalan Baru 1'])[0]);
        $payload = $this->privateData()->find($a['id']);
        self::assertSame([$this->nik(), self::KK, 'Jalan Baru 1'], [$payload['nik'], $payload['kk'], $payload['address_ktp']]);

        // NIK milik penyewa lain ditolak; NIK yang rusak juga.
        [$st, $body] = $this->api('POST', "/api/admin/renters/{$b['id']}/identity", ['nik' => $this->nik()]);
        self::assertSame(422, $st);
        self::assertStringContainsString('PNY-001', $body['error']['fields']['nik']);
        self::assertSame(422, $this->api('POST', "/api/admin/renters/{$b['id']}/identity", ['nik' => '3273013102950005'])[0]);

        // NIK asli yang tanggal lahirnya beda dengan data tersimpan: disimpan, penyewa masuk cek manual.
        $otherBirth = Seeder::syntheticNik('05', '1995-07-23', 'P', 5);
        self::assertSame(200, $this->api('POST', "/api/admin/renters/{$b['id']}/identity", ['nik' => $otherBirth])[0]);
        self::assertSame($otherBirth, $this->privateData()->find($b['id'])['nik']);
        $row = self::pdo()->query("SELECT verification, verification_note FROM renters WHERE id = {$b['id']}")->fetch();
        self::assertSame('perlu_cek_manual', $row['verification']);
        self::assertStringContainsString('cocokkan dengan KTP fisik', (string) $row['verification_note']);
    }

    public function testSeedFillsSyntheticIdentityAndKeepsEdits(): void
    {
        $seeder = new \MotoGuard\Support\Seeder(self::pdo(), self::APP_KEY, $this->clock);
        $seeder->run('sandi-demo-uji');
        $repo = $this->privateData();
        $rows = self::pdo()->query('SELECT id, nik_hmac, kk_hmac FROM renters ORDER BY id')->fetchAll();
        foreach ($rows as $row) {
            $payload = $repo->find((int) $row['id']);
            self::assertSame($row['nik_hmac'], Nik::hmac((string) $payload['nik'], self::APP_KEY));
            self::assertNotNull($row['kk_hmac']);
        }

        $first = (int) $rows[0]['id'];
        $repo->upsert($first, array_merge($repo->find($first), ['address_ktp' => 'Diubah admin']));
        $seeder->run('sandi-demo-uji');
        self::assertSame('Diubah admin', $repo->find($first)['address_ktp']);
    }

    /** Petugas sungguhan yang login; bila $mfa, lewat verifikasi TOTP. */
    private function loginPetugas(bool $mfa): ?TOTP
    {
        self::pdo()->prepare("INSERT INTO users (email, name, password_hash, role) VALUES ('teller@motoguard.test', 'Teller', ?, 'petugas')")
            ->execute([Auth::hash('SandiTeller123!')]);
        $totp = null;
        if ($mfa) {
            $userId = (int) self::pdo()->lastInsertId();
            $service = new MfaService(self::pdo(), $this->clock);
            $totp = TOTP::createFromSecret($service->beginEnrollment($userId, 'teller@motoguard.test')['secret']);
            self::assertNotNull($service->confirmEnrollment($userId, $this->otp($totp)));
        }
        $this->api('POST', '/login', ['email' => 'teller@motoguard.test', 'password' => 'SandiTeller123!']);
        if ($totp !== null) {
            self::assertSame(200, $this->api('POST', '/api/auth/mfa-verify', ['code' => $this->otp($totp)])[0]);
        }

        return $totp;
    }

    private function otp(TOTP $totp): string
    {
        return $totp->at(max(1, $this->clock->now()->getTimestamp()));
    }

    private function renterWithNumbers(): int
    {
        $this->login();
        [, $made] = $this->api('POST', '/api/renters', $this->form());
        $this->session->destroy();

        return (int) $made['id'];
    }

    /** @return list<array<string, mixed>> */
    private function auditRows(string $action): array
    {
        $st = self::pdo()->prepare('SELECT * FROM audit_logs WHERE action = ?');
        $st->execute([$action]);

        return $st->fetchAll();
    }

    public function testAdminRevealReturnsNumbersAndIsAudited(): void
    {
        $this->login();
        [, $made] = $this->api('POST', '/api/renters', $this->form());

        $res = $this->request('POST', "/api/admin/renters/{$made['id']}/reveal", [], [
            'accept' => 'application/json', 'x-csrf-token' => $this->app()->csrf()->token(),
        ]);
        self::assertSame(200, $res->status);
        self::assertSame(['nik' => $this->nik(), 'kk' => self::KK, 'hide_after_sec' => 60], $res->jsonBody());
        self::assertSame('private, no-store', $res->headers['Cache-Control']);

        $rows = $this->auditRows('renter_identity_revealed');
        self::assertCount(1, $rows);
        self::assertSame(['1', 'fields=nik,kk'], [(string) $rows[0]['actor_user_id'], $rows[0]['reason']]);
        $this->assertNowhereInDb($this->nik());
        $this->assertNowhereInDb(self::KK);
    }

    public function testRevealNeedsCsrfToken(): void
    {
        $this->login();
        [, $made] = $this->api('POST', '/api/renters', $this->form());
        $res = $this->request('POST', "/api/admin/renters/{$made['id']}/reveal", [], ['accept' => 'application/json']);
        self::assertSame(403, $res->status);
        self::assertCount(0, $this->auditRows('renter_identity_revealed'));
    }

    public function testPetugasWithoutMfaCannotReveal(): void
    {
        $id = $this->renterWithNumbers();
        $this->loginPetugas(false);

        [$st, $body] = $this->api('POST', "/api/admin/renters/{$id}/reveal");
        self::assertSame(403, $st);
        self::assertSame('FORBIDDEN', $body['error']['code']);
        self::assertStringNotContainsString($this->nik(), (string) json_encode($body));
        self::assertCount(0, $this->auditRows('renter_identity_revealed'));
        self::assertSame('denied', $this->auditRows('renter_identity_reveal_denied')[0]['result']);
    }

    public function testPetugasNeedsMfaVerifiedWithinTenMinutes(): void
    {
        $id = $this->renterWithNumbers();
        $totp = $this->loginPetugas(true);
        self::assertNotNull($totp);
        self::assertSame(200, $this->api('POST', "/api/admin/renters/{$id}/reveal")[0]);

        $this->clock->advance('+11 minutes');
        [$st, $body] = $this->api('POST', "/api/admin/renters/{$id}/reveal");
        self::assertSame([403, 'MFA_REQUIRED'], [$st, $body['error']['code']]);

        self::assertSame(200, $this->api('POST', '/api/auth/reauth', ['password' => 'SandiTeller123!', 'mfa_code' => $this->otp($totp)])[0]);
        self::assertSame(200, $this->api('POST', "/api/admin/renters/{$id}/reveal")[0]);
    }
}
