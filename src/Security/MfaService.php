<?php

declare(strict_types=1);

namespace MotoGuard\Security;

use MotoGuard\Auth\Auth;
use MotoGuard\Support\Clock;
use OTPHP\TOTP;
use PDO;

/**
 * MFA TOTP (RFC 6238 melalui spomky-labs/otphp) + single-use hashed recovery codes.
 * Secret TOTP disimpan terenkripsi AES-256-GCM menggunakan `DATA_ENCRYPTION_KEY`.
 */
final class MfaService
{
    public const KEY_ENV = 'DATA_ENCRYPTION_KEY';
    public const RECOVERY_CODE_COUNT = 8;
    public const ISSUER = 'MotoGuard';

    public function __construct(private PDO $db, private Clock $clock) {}

    public function isEnabled(int $userId): bool
    {
        $st = $this->db->prepare('SELECT enabled_at FROM user_mfa WHERE user_id = ?');
        $st->execute([$userId]);
        $val = $st->fetchColumn();

        return is_string($val) && $val !== '';
    }

    /**
     * Mulai pendaftaran MFA: buat secret baru, simpan terenkripsi dengan enabled_at = NULL.
     *
     * @return array{secret: string, provisioning_uri: string}
     */
    public function beginEnrollment(int $userId, string $email): array
    {
        $totp = TOTP::generate();
        $totp->setIssuer(self::ISSUER);
        $totp->setLabel($email);
        $secret = $totp->getSecret();

        $key = Crypto::keyFromEnv(self::KEY_ENV, 1);
        $enc = Crypto::encrypt($secret, $key, self::aad($userId));
        $now = $this->clock->now()->format('Y-m-d H:i:s.v');

        $this->db->prepare(
            'INSERT INTO user_mfa (user_id, secret_ciphertext, secret_nonce, secret_tag, key_version, enabled_at, created_at)
             VALUES (?, ?, ?, ?, 1, NULL, ?)
             ON DUPLICATE KEY UPDATE
               secret_ciphertext = VALUES(secret_ciphertext),
               secret_nonce = VALUES(secret_nonce),
               secret_tag = VALUES(secret_tag),
               key_version = 1,
               enabled_at = NULL',
        )->execute([$userId, $enc['ciphertext'], $enc['nonce'], $enc['tag'], $now]);

        return [
            'secret' => $secret,
            'provisioning_uri' => $totp->getProvisioningUri(),
        ];
    }

    /**
     * Konfirmasi pendaftaran MFA dengan kode TOTP pertama; hasilkan recovery codes sekali tampil (disimpan hash Argon2id).
     *
     * @return list<string>|null recovery codes (plaintext sekali tampil) atau null jika kode salah
     */
    public function confirmEnrollment(int $userId, string $code): ?array
    {
        $secret = $this->loadSecret($userId, false);
        if ($secret === null || !$this->verifyTotpSecret($secret, $code)) {
            return null;
        }
        $now = $this->clock->now()->format('Y-m-d H:i:s.v');
        $plainCodes = [];
        for ($i = 0; $i < self::RECOVERY_CODE_COUNT; ++$i) {
            $raw = strtoupper(bin2hex(random_bytes(4)));
            $plainCodes[] = substr($raw, 0, 4) . '-' . substr($raw, 4, 4);
        }

        $this->db->beginTransaction();
        try {
            $this->db->prepare('UPDATE user_mfa SET enabled_at = ? WHERE user_id = ?')->execute([$now, $userId]);
            $this->db->prepare('DELETE FROM user_recovery_codes WHERE user_id = ?')->execute([$userId]);
            $ins = $this->db->prepare('INSERT INTO user_recovery_codes (user_id, code_hash, created_at) VALUES (?, ?, ?)');
            foreach ($plainCodes as $c) {
                $ins->execute([$userId, Auth::hash($c), $now]);
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }

        return $plainCodes;
    }

    /** Verifikasi kode TOTP 6 digit atau recovery code (single-use). */
    public function verifyCode(int $userId, string $input): bool
    {
        $trimmed = trim($input);
        if ($trimmed === '') {
            return false;
        }
        $secret = $this->loadSecret($userId, true);
        if ($secret === null) {
            return false;
        }
        $digits = preg_replace('/\s+/', '', $trimmed) ?? '';
        if (preg_match('/^\d{6}$/', $digits) === 1 && $this->verifyTotpSecret($secret, $digits)) {
            return true;
        }

        // Coba recovery code sekali pakai.
        $norm = strtoupper($trimmed);
        $st = $this->db->prepare('SELECT id, code_hash FROM user_recovery_codes WHERE user_id = ? AND used_at IS NULL');
        $st->execute([$userId]);
        foreach ($st->fetchAll() as $row) {
            if (password_verify($norm, (string) $row['code_hash'])) {
                $this->db->prepare('UPDATE user_recovery_codes SET used_at = ? WHERE id = ? AND used_at IS NULL')
                    ->execute([$this->clock->now()->format('Y-m-d H:i:s.v'), (int) $row['id']]);

                return true;
            }
        }

        return false;
    }

    public function disable(int $userId): void
    {
        $this->db->beginTransaction();
        try {
            $this->db->prepare('DELETE FROM user_mfa WHERE user_id = ?')->execute([$userId]);
            $this->db->prepare('DELETE FROM user_recovery_codes WHERE user_id = ?')->execute([$userId]);
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    private function loadSecret(int $userId, bool $requireEnabled): ?string
    {
        $sql = 'SELECT secret_ciphertext, secret_nonce, secret_tag, key_version, enabled_at FROM user_mfa WHERE user_id = ?';
        $st = $this->db->prepare($sql);
        $st->execute([$userId]);
        $row = $st->fetch();
        if (!is_array($row)) {
            return null;
        }
        if ($requireEnabled && ($row['enabled_at'] === null || $row['enabled_at'] === '')) {
            return null;
        }
        $key = Crypto::keyFromEnv(self::KEY_ENV, max(1, (int) $row['key_version']));

        return Crypto::decrypt(
            (string) $row['secret_ciphertext'],
            (string) $row['secret_nonce'],
            (string) $row['secret_tag'],
            $key,
            self::aad($userId),
        );
    }

    private function verifyTotpSecret(string $secret, string $code): bool
    {
        if ($secret === '' || $code === '') {
            return false;
        }
        $totp = TOTP::createFromSecret($secret);

        return $totp->verify($code, max(1, $this->clock->now()->getTimestamp()), 1);
    }

    private static function aad(int $userId): string
    {
        return "user_mfa:{$userId}";
    }
}
