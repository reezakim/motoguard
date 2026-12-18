<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Integration;

use MotoGuard\Repo\DocumentRepo;
use MotoGuard\Security\DocumentStorage;
use MotoGuard\Support\DocumentIntake;
use MotoGuard\Support\Seeder;

/** Hapus penyewa: tanpa riwayat → baris hilang; dengan riwayat → data pribadi dikosongkan, sewa tetap utuh. */
final class RenterDeleteTest extends DbTestCase
{
    private string $privateDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->privateDir = sys_get_temp_dir() . '/mg_del_test_' . bin2hex(random_bytes(4));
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

    private function nik(): string
    {
        return Seeder::syntheticNik('05', '1995-07-22', 'P', 41);
    }

    /** @return array{id: int, code: string} */
    private function renter(): array
    {
        [$st, $body] = $this->api('POST', '/api/renters', [
            'name' => 'Euis Komariah', 'nik' => $this->nik(), 'kk' => '3273051207090042', 'birth_date' => '1995-07-22',
            'gender' => 'P', 'phone' => '0812 9988 7766', 'selfie' => true, 'address_ktp' => 'Jalan Contoh No. 7',
        ]);
        self::assertSame(201, $st);
        $code = (string) self::pdo()->query('SELECT code FROM renters WHERE id = ' . (int) $body['id'])->fetchColumn();

        return ['id' => (int) $body['id'], 'code' => $code];
    }

    private function attach(int $renterId): string
    {
        $im = imagecreatetruecolor(16, 16);
        \assert($im instanceof \GdImage);
        ob_start();
        imagepng($im);
        $png = (string) ob_get_clean();
        (new DocumentIntake(new DocumentRepo(self::pdo(), $this->clock, new DocumentStorage())))
            ->accept($renterId, 'ktp', ['name' => 'ktp.png', 'error' => UPLOAD_ERR_OK, 'content' => $png]);

        return (string) self::pdo()->query('SELECT storage_key FROM renter_documents WHERE renter_id = ' . $renterId)->fetchColumn();
    }

    private function rental(int $renterId, string $status): void
    {
        $this->unit(1);
        self::pdo()->prepare(
            "INSERT INTO rentals (code, unit_id, renter_id, start_at, end_at, status, daily_rate, total)
             VALUES (?, 1, ?, '2026-12-01 01:00:00', '2026-12-02 01:00:00', ?, 100000, 100000)",
        )->execute(['TRX-UJI-' . $status, $renterId, $status]);
    }

    /** @return list<string> */
    private function files(): array
    {
        return array_map('basename', glob($this->privateDir . '/*') ?: []);
    }

    public function testRenterWithoutHistoryIsRemovedWithFilesAndAudited(): void
    {
        $this->login();
        $r = $this->renter();
        $this->attach($r['id']);
        self::assertNotSame([], $this->files());

        [$st, $body] = $this->api('POST', "/api/renters/{$r['id']}/delete", ['confirm' => strtolower($r['code'])]);

        self::assertSame(200, $st);
        self::assertSame('dihapus', $body['mode']);
        foreach (['renters' => 'id', 'renter_private_data' => 'renter_id', 'renter_documents' => 'renter_id'] as $table => $col) {
            self::assertSame(0, (int) self::pdo()->query("SELECT COUNT(*) FROM {$table} WHERE {$col} = {$r['id']}")->fetchColumn(), $table);
        }
        self::assertSame([], $this->files(), 'berkas lampiran terenkripsi ikut dihapus dari disk');
        $audit = self::pdo()->query("SELECT reason FROM audit_logs WHERE action = 'renter_deleted'")->fetchColumn();
        self::assertSame("code={$r['code']};mode=dihapus;documents=1", $audit);
    }

    public function testRenterWithHistoryIsAnonymizedAndCanRegisterAgain(): void
    {
        $this->login();
        $r = $this->renter();
        $this->attach($r['id']);
        $this->rental($r['id'], 'selesai');

        [$st, $body] = $this->api('POST', "/api/renters/{$r['id']}/delete", ['confirm' => $r['code']]);

        self::assertSame(200, $st);
        self::assertSame('dianonimkan', $body['mode']);
        $row = self::pdo()->query("SELECT * FROM renters WHERE id = {$r['id']}")->fetch();
        self::assertSame('Penyewa dihapus', $row['name']);
        self::assertSame('-', $row['nik_masked']);
        self::assertNull($row['kk_hmac']);
        self::assertNull($row['birth_date']);
        self::assertNotNull($row['deleted_at']);
        self::assertSame(0, (int) self::pdo()->query("SELECT COUNT(*) FROM renter_private_data WHERE renter_id = {$r['id']}")->fetchColumn());
        self::assertSame([], $this->files());
        self::assertSame(1, (int) self::pdo()->query("SELECT COUNT(*) FROM rentals WHERE renter_id = {$r['id']}")->fetchColumn(), 'riwayat sewa tetap');

        [, $list] = $this->api('GET', '/api/admin/renters');
        self::assertSame([], $list['renters']);
        self::assertSame(0, $list['counts']['semua']);
        self::assertSame(404, $this->api('GET', "/api/admin/renters/{$r['id']}")[0]);

        // NIK dan HP yang sama boleh didaftarkan lagi: HMAC lama sudah diganti acak.
        $again = $this->renter();
        self::assertNotSame($r['id'], $again['id']);
    }

    public function testDeleteIsRefusedWhileRentalOpenOrBlacklistedOrCodeWrong(): void
    {
        $this->login();
        $r = $this->renter();

        [$st, $body] = $this->api('POST', "/api/renters/{$r['id']}/delete", ['confirm' => 'PNY-999']);
        self::assertSame(422, $st);
        self::assertSame("Ketik {$r['code']} persis untuk menghapus.", $body['error']['fields']['confirm']);

        $this->rental($r['id'], 'aktif');
        [$st, $body] = $this->api('POST', "/api/renters/{$r['id']}/delete", ['confirm' => $r['code']]);
        self::assertSame(409, $st);
        self::assertStringContainsString('TRX-UJI-aktif', $body['error']['message']);

        self::pdo()->exec("UPDATE rentals SET status = 'selesai'");
        self::pdo()->exec("UPDATE renters SET blacklisted = 1 WHERE id = {$r['id']}");
        [$st, $body] = $this->api('POST', "/api/renters/{$r['id']}/delete", ['confirm' => $r['code']]);
        self::assertSame(409, $st);
        self::assertStringContainsString('blacklist', $body['error']['message']);

        self::assertSame(1, (int) self::pdo()->query('SELECT COUNT(*) FROM renters WHERE deleted_at IS NULL')->fetchColumn());
    }

    public function testOnlyAdminWithRecentReauthMayDelete(): void
    {
        $this->login('petugas');
        $r = $this->renter();
        self::assertSame(403, $this->api('POST', "/api/renters/{$r['id']}/delete", ['confirm' => $r['code']])[0]);

        self::pdo()->exec("UPDATE users SET role = 'admin' WHERE id = 1");
        $this->session->set('reauth_at', $this->clock->now()->getTimestamp() - 3600);
        [$st, $body] = $this->api('POST', "/api/renters/{$r['id']}/delete", ['confirm' => $r['code']]);
        self::assertSame(403, $st);
        self::assertSame('REAUTH_REQUIRED', $body['error']['code']);
        self::assertSame(1, (int) self::pdo()->query('SELECT COUNT(*) FROM renters')->fetchColumn());
    }
}
