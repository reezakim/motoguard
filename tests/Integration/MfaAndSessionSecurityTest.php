<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Integration;

use MotoGuard\Auth\Auth;
use MotoGuard\Support\Log;
use OTPHP\TOTP;

/**
 * Uji keamanan sesi, MFA TOTP + recovery codes, timeout idle/absolute, dan redaksi PII pada logger.
 */
final class MfaAndSessionSecurityTest extends DbTestCase
{
    public function testAdminMfaEnrollmentLoginAndSingleUseRecoveryCode(): void
    {
        self::pdo()->prepare("INSERT INTO users (email, name, password_hash, role) VALUES ('adm-mfa@motoguard.test', 'Admin MFA', ?, 'admin')")
            ->execute([Auth::hash('SandiAdminMfa123!')]);

        // 1. Login awal sebelum MFA aktif → 200
        [$st] = $this->api('POST', '/login', ['email' => 'adm-mfa@motoguard.test', 'password' => 'SandiAdminMfa123!']);
        self::assertSame(200, $st);

        // 2. Setup MFA → terima secret & provisioning_uri
        [$setupSt, $setup] = $this->api('POST', '/api/admin/mfa/setup');
        self::assertSame(200, $setupSt);
        $secret = (string) $setup['secret'];
        self::assertNotSame('', $secret);
        self::assertStringContainsString('otpauth://totp/', (string) $setup['provisioning_uri']);

        // Secret di DB terenkripsi (bukan plaintext).
        $rawBlob = (string) self::pdo()->query('SELECT secret_ciphertext FROM user_mfa')->fetchColumn();
        self::assertStringNotContainsString($secret, $rawBlob);

        // 3. Konfirmasi dengan kode salah → 422
        self::assertSame(422, $this->api('POST', '/api/admin/mfa/confirm', ['code' => '000000'])[0]);

        // 4. Konfirmasi dengan kode TOTP valid → 200 + 8 recovery codes (disimpan sebagai hash).
        $totp = TOTP::createFromSecret($secret);
        $validCode = $totp->at(max(1, $this->clock->now()->getTimestamp()));
        [$confSt, $conf] = $this->api('POST', '/api/admin/mfa/confirm', ['code' => $validCode]);
        self::assertSame(200, $confSt);
        self::assertCount(8, $conf['recovery_codes']);
        $firstRecovery = (string) $conf['recovery_codes'][0];
        $storedHashes = self::pdo()->query('SELECT code_hash FROM user_recovery_codes')->fetchAll(\PDO::FETCH_COLUMN);
        self::assertNotContains($firstRecovery, $storedHashes);

        // 5. Logout lalu login ulang → 202 mfa_required dan belum mendapat akses admin!
        $this->api('POST', '/logout');
        [$mfaReqSt, $mfaReq] = $this->api('POST', '/login', ['email' => 'adm-mfa@motoguard.test', 'password' => 'SandiAdminMfa123!']);
        self::assertSame(202, $mfaReqSt);
        self::assertTrue($mfaReq['mfa_required']);
        self::assertSame(401, $this->api('GET', '/api/admin/renters')[0]);

        // 6. Verifikasi dengan kode TOTP valid → 200 dan akses admin terbuka.
        $code2 = $totp->at(max(1, $this->clock->now()->getTimestamp()));
        [$verSt] = $this->api('POST', '/api/auth/mfa-verify', ['code' => $code2]);
        self::assertSame(200, $verSt);
        self::assertSame(200, $this->api('GET', '/api/admin/renters')[0]);

        // 7. Login lagi menggunakan recovery code sekali pakai → sukses sekali, lalu gagal saat dipakai ulang.
        $this->api('POST', '/logout');
        self::assertSame(202, $this->api('POST', '/login', ['email' => 'adm-mfa@motoguard.test', 'password' => 'SandiAdminMfa123!'])[0]);
        self::assertSame(200, $this->api('POST', '/api/auth/mfa-verify', ['code' => $firstRecovery])[0]);

        $this->api('POST', '/logout');
        self::assertSame(202, $this->api('POST', '/login', ['email' => 'adm-mfa@motoguard.test', 'password' => 'SandiAdminMfa123!'])[0]);
        self::assertSame(422, $this->api('POST', '/api/auth/mfa-verify', ['code' => $firstRecovery])[0]);
    }

    public function testSessionIdleAndAbsoluteTimeoutsEnforced(): void
    {
        self::pdo()->prepare("INSERT INTO users (email, name, password_hash, role) VALUES ('adm-to@motoguard.test', 'Admin Timeout', ?, 'admin')")
            ->execute([Auth::hash('SandiTimeout123!')]);

        [$st] = $this->api('POST', '/login', ['email' => 'adm-to@motoguard.test', 'password' => 'SandiTimeout123!']);
        self::assertSame(200, $st);

        // Idle > 20 menit → sesi admin berakhir (401).
        $this->clock->advance('+21 minutes');
        self::assertSame(401, $this->api('GET', '/api/admin/renters')[0]);

        // Login lagi dan tetap aktif tiap 10 menit hingga > 8 jam → absolute timeout memutus sesi.
        self::assertSame(200, $this->api('POST', '/login', ['email' => 'adm-to@motoguard.test', 'password' => 'SandiTimeout123!'])[0]);
        for ($i = 0; $i < 48; ++$i) {
            $this->clock->advance('+10 minutes');
            $this->api('GET', '/api/admin/renters');
        }
        $this->clock->advance('+10 minutes');
        self::assertSame(401, $this->api('GET', '/api/admin/renters')[0]);
    }

    public function testLoggerRedactsSensitiveKeysAndPiiPatterns(): void
    {
        $redacted = Log::redact([
            'password' => 'rahasia123',
            'nik' => '3273011403900001',
            'phone' => '081221340001',
            'lat' => -6.891512,
            'address' => 'Jl. Merdeka 1',
            'note' => 'Hubungi 081221340001 atau user@example.com NIK 3273011403900001 di -6.891512, 107.617012',
            'safe_id' => 42,
        ]);

        self::assertSame('[REDACTED]', $redacted['password']);
        self::assertSame('[REDACTED]', $redacted['nik']);
        self::assertSame('[REDACTED]', $redacted['phone']);
        self::assertSame('[REDACTED]', $redacted['lat']);
        self::assertSame('[REDACTED]', $redacted['address']);
        self::assertSame(42, $redacted['safe_id']);
        self::assertStringNotContainsString('3273011403900001', (string) $redacted['note']);
        self::assertStringNotContainsString('081221340001', (string) $redacted['note']);
        self::assertStringNotContainsString('user@example.com', (string) $redacted['note']);
        self::assertStringNotContainsString('-6.891512', (string) $redacted['note']);
    }
}
