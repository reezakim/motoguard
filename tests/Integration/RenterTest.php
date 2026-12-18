<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Integration;

use MotoGuard\Domain\Nik;
use MotoGuard\Domain\Phone;
use MotoGuard\Support\Seeder;

final class RenterTest extends DbTestCase
{
    private const KEY = 'abababababababababababababababababababababababababababababababab';

    /** NIK sintetis valid untuk perempuan lahir 22-07-1995 (Kota Bandung). */
    private function nik(): string
    {
        return Seeder::syntheticNik('05', '1995-07-22', 'P', 77);
    }

    /**
     * @param array<string, mixed> $over
     *
     * @return array<string, mixed>
     */
    private function form(array $over = []): array
    {
        return $over + ['name' => 'Euis Komariah', 'nik' => $this->nik(), 'birth_date' => '1995-07-22', 'gender' => 'P',
            'phone' => '0812 9988 7766', 'sim_valid_until' => '2028-01-01', 'selfie' => true];
    }

    private function existing(string $code, string $nik, string $phone, bool $blacklisted = false): void
    {
        self::pdo()->prepare(
            "INSERT INTO renters (code, name, nik_hmac, nik_masked, phone_hmac, phone_masked, gender, birth_date, verification, blacklisted)
             VALUES (?, 'Penyewa Lama', ?, 'x', ?, 'x', 'L', '1990-01-01', 'lolos', ?)",
        )->execute([$code, Nik::hmac($nik, self::KEY), Phone::hmac($phone, self::KEY), (int) $blacklisted]);
    }

    /** @return array<string, string> */
    private function rules(mixed $body): array
    {
        return array_column(array_map(static fn(array $r) => ['k' => $r['rule'], 'v' => $r['ok'] ? 'ok' : 'gagal'], $body['rules']), 'v', 'k');
    }

    public function testLolosStoresOnlyHmacAndMasked(): void
    {
        $this->login();
        [$st, $body] = $this->api('POST', '/api/renters', $this->form());
        self::assertSame(201, $st);
        self::assertSame('lolos', $body['result']);
        self::assertSame('PNY-001', $body['code']);
        $row = self::pdo()->query('SELECT * FROM renters')->fetch();
        self::assertSame(Nik::hmac($this->nik(), self::KEY), $row['nik_hmac']);
        self::assertStringNotContainsString(substr($this->nik(), 4, 8), (string) $row['nik_masked']);
        self::assertSame('0812****7766', $row['phone_masked']);
    }

    public function testR1BirthDateDifferentFromNikIsSavedForManualCheck(): void
    {
        $this->login();
        [, $check] = $this->api('POST', '/api/renters/check', $this->form(['birth_date' => '1995-07-23']));
        self::assertSame('perlu_cek_manual', $check['result']);
        self::assertSame(['R1' => 'ok', 'R2' => 'ok', 'R3' => 'ok'], $this->rules($check));
        self::assertTrue($check['rules'][0]['warn']);

        [$st, $body] = $this->api('POST', '/api/renters', $this->form(['birth_date' => '1995-07-23']));
        self::assertSame(201, $st);
        $row = self::pdo()->query('SELECT verification, verification_note FROM renters WHERE id = ' . (int) $body['id'])->fetch();
        self::assertSame('perlu_cek_manual', $row['verification']);
        self::assertStringContainsString('beda dengan isian', (string) $row['verification_note']);

        // Setelah dicocokkan dengan KTP fisik, admin meloloskan dengan alasan.
        [$st, $ok] = $this->api('POST', "/api/renters/{$body['id']}/approve", ['reason' => 'KTP fisik diperiksa, NIK memang begitu.']);
        self::assertSame(200, $st);
        self::assertSame('lolos', $ok['verification']);
    }

    public function testR1WrongGenderIsWarningButMissingSelfieIsRejected(): void
    {
        $this->login();
        [$st, $body] = $this->api('POST', '/api/renters', $this->form(['gender' => 'L', 'selfie' => false]));
        self::assertSame(422, $st);
        self::assertArrayNotHasKey('gender', $body['error']['fields']);
        self::assertArrayHasKey('selfie', $body['error']['fields']);

        [$st, $body] = $this->api('POST', '/api/renters', $this->form(['gender' => 'L']));
        self::assertSame(201, $st);
        self::assertSame('perlu_cek_manual', $body['verification'] ?? self::pdo()->query('SELECT verification FROM renters')->fetchColumn());
    }

    public function testR1ShortNikMessage(): void
    {
        $this->login();
        [, $body] = $this->api('POST', '/api/renters', $this->form(['nik' => '327301220795']));
        self::assertSame('NIK harus 16 digit, sekarang 12.', $body['error']['fields']['nik']);
    }

    public function testR2DuplicatePhoneNeedsManualCheckThenApprove(): void
    {
        $this->login();
        $this->existing('PNY-001', '3273011403900001', '081299887766');
        [$st, $body] = $this->api('POST', '/api/renters', $this->form());
        self::assertSame(201, $st);
        self::assertSame('perlu_cek_manual', $body['result']);
        $note = (string) self::pdo()->query("SELECT verification_note FROM renters WHERE code = 'PNY-002'")->fetchColumn();
        self::assertStringContainsString('No HP sudah dipakai PNY-001', $note);

        self::assertSame(422, $this->api('POST', "/api/renters/{$body['id']}/approve", ['reason' => ''])[0]);
        self::assertSame(200, $this->api('POST', "/api/renters/{$body['id']}/approve", ['reason' => 'HP milik suaminya, sudah ditelepon'])[0]);
        self::assertSame('lolos', self::pdo()->query("SELECT verification FROM renters WHERE id = {$body['id']}")->fetchColumn());
    }

    public function testR2DuplicateNik(): void
    {
        $this->login();
        $this->existing('PNY-001', $this->nik(), '081200000001');
        [, $check] = $this->api('POST', '/api/renters/check', $this->form());
        self::assertSame('ditolak', $check['result']);
        self::assertSame(['R1' => 'ok', 'R2' => 'gagal', 'R3' => 'ok'], $this->rules($check));
        self::assertStringStartsWith('NIK sudah dipakai PNY-001', $check['rules'][1]['checks'][0]['message']);
    }

    public function testR3BlacklistedNikCannotBeRegisteredAgain(): void
    {
        $this->login();
        $this->existing('PNY-001', $this->nik(), '081200000001', true);
        [, $check] = $this->api('POST', '/api/renters/check', $this->form());
        self::assertSame(['R1' => 'ok', 'R2' => 'ok', 'R3' => 'gagal'], $this->rules($check));
        [$st, $body] = $this->api('POST', '/api/renters', $this->form());
        self::assertSame(422, $st);
        self::assertStringContainsString('blacklist', $body['error']['fields']['nik']);
    }

    public function testR3BlacklistedPhoneIsSavedAsRejected(): void
    {
        $this->login();
        $this->existing('PNY-001', '3273011403900001', '081299887766', true);
        [$st, $body] = $this->api('POST', '/api/renters', $this->form());
        self::assertSame(201, $st);
        self::assertSame('ditolak', $body['result']);
    }

    public function testBlacklistToggleRequiresReason(): void
    {
        $this->login();
        $this->existing('PNY-001', '3273011403900001', '081200000001');
        self::assertSame(422, $this->api('POST', '/api/renters/1/blacklist', ['on' => true])[0]);
        self::assertSame(200, $this->api('POST', '/api/renters/1/blacklist', ['on' => '1', 'reason' => 'Motor dibawa ke luar kota'])[0]);
        self::assertSame(1, (int) self::pdo()->query('SELECT blacklisted FROM renters WHERE id = 1')->fetchColumn());
        self::assertSame(200, $this->api('POST', '/api/renters/1/blacklist', ['on' => false])[0]);
        self::assertSame(0, (int) self::pdo()->query('SELECT blacklisted FROM renters WHERE id = 1')->fetchColumn());
    }

    public function testPagesRenderWithoutFullNik(): void
    {
        $this->login();
        $this->api('POST', '/api/renters', $this->form());
        foreach (['/penyewa', '/penyewa?id=1', '/penyewa?baru=1', '/penyewa?f=cek&q=euis'] as $path) {
            [$p, $qs] = array_pad(explode('?', $path, 2), 2, '');
            parse_str($qs, $query);
            $res = $this->app()->kernel()->handle(new \MotoGuard\Http\Request('GET', $p, $query, [], []));
            self::assertSame(200, $res->status, $path);
            self::assertStringNotContainsString($this->nik(), $res->body);
        }
    }
}
