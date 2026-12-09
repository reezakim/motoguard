<?php

declare(strict_types=1);

namespace MotoGuard\Domain;

/** NIK: disimpan sebagai HMAC (untuk deteksi duplikat R2) + versi tersamar. Tidak pernah utuh. */
final class Nik
{
    public static function normalize(string $nik): string
    {
        return preg_replace('/\D/', '', $nik) ?? '';
    }

    /** 3273********0001 */
    public static function mask(string $nik): string
    {
        $n = self::normalize($nik);
        if (strlen($n) < 8) {
            return str_repeat('*', strlen($n));
        }

        return substr($n, 0, 4) . str_repeat('*', strlen($n) - 8) . substr($n, -4);
    }

    /** HMAC-SHA256 hex; $keyHex = APP_KEY (hex 32 byte). */
    public static function hmac(string $nik, string $keyHex): string
    {
        return Hmac::of('nik', self::normalize($nik), $keyHex);
    }
}
