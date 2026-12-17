<?php

declare(strict_types=1);

namespace MotoGuard\Support;

/**
 * Log JSON satu baris ke stdout/stderr dengan redaksi PII otomatis sebelum masuk logger.
 * Tidak boleh mencatat NIK, nomor HP, alamat, koordinat, password, cookie, token, key, atau isi file.
 */
final class Log
{
    public static bool $muted = false;

    /** @var list<string> */
    private const REDACT_KEYS = [
        'password', 'pass', 'pwd', 'password_hash',
        'nik', 'nik_raw', 'kk', 'no_kk', 'ktp', 'sim',
        'phone', 'no_hp', 'hp', 'phone_number',
        'address', 'alamat', 'street',
        'lat', 'lng', 'latitude', 'longitude', 'coords',
        'token', 'secret', 'key', 'app_key', 'encryption_key', 'cookie', 'authorization', 'csrf', '_csrf',
        'file', 'bytes', 'content', 'ciphertext', 'recovery_code', 'totp',
        'email',
    ];

    /** @param array<string, mixed> $ctx */
    public static function info(string $msg, array $ctx = []): void
    {
        self::write('info', $msg, $ctx);
    }

    /** @param array<string, mixed> $ctx */
    public static function warn(string $msg, array $ctx = []): void
    {
        self::write('warn', $msg, $ctx);
    }

    /** @param array<string, mixed> $ctx */
    public static function error(string $msg, array $ctx = []): void
    {
        self::write('error', $msg, $ctx);
    }

    /**
     * Redaksi rekursif sebelum serialisasi log.
     *
     * @param array<string, mixed> $ctx
     *
     * @return array<string, mixed>
     */
    public static function redact(array $ctx): array
    {
        $out = [];
        foreach ($ctx as $k => $v) {
            $kl = strtolower((string) $k);
            if (self::isSensitiveKey($kl)) {
                $out[$k] = '[REDACTED]';
                continue;
            }
            if (is_array($v)) {
                $out[$k] = self::redact($v);
            } elseif (is_string($v)) {
                $out[$k] = self::redactString($v);
            } else {
                $out[$k] = $v;
            }
        }

        return $out;
    }

    private static function isSensitiveKey(string $lowerKey): bool
    {
        foreach (self::REDACT_KEYS as $needle) {
            if ($lowerKey === $needle || str_contains($lowerKey, $needle)) {
                return true;
            }
        }

        return false;
    }

    private static function redactString(string $s): string
    {
        // Redaksi NIK 16 digit, nomor HP Indonesia, koordinat presisi, dan email.
        $s = (string) preg_replace('/\b\d{16}\b/', '[REDACTED_NIK]', $s);
        $s = (string) preg_replace('/\b(?:\+?62|0)8\d{7,11}\b/', '[REDACTED_PHONE]', $s);
        $s = (string) preg_replace('/-?\d{1,3}\.\d{4,}\s*,\s*-?\d{1,3}\.\d{4,}/', '[REDACTED_COORD]', $s);
        $s = (string) preg_replace('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', '[REDACTED_EMAIL]', $s);

        return $s;
    }

    /** @param array<string, mixed> $ctx */
    private static function write(string $level, string $msg, array $ctx): void
    {
        if (self::$muted) {
            return;
        }
        $safe = self::redact($ctx);
        $line = json_encode(
            ['ts' => gmdate('Y-m-d\TH:i:s\Z'), 'level' => $level, 'msg' => self::redactString($msg)] + $safe,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE,
        );
        $stream = PHP_SAPI === 'cli' ? ($level === 'info' ? 'php://stdout' : 'php://stderr') : 'php://stderr';
        file_put_contents($stream, $line . "\n", FILE_APPEND);
    }
}
