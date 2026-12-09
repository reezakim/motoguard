<?php

declare(strict_types=1);

namespace MotoGuard\Domain;

final class Phone
{
    /** Bentuk kanonik 62xxxxxxxxx (0812… / +62812… / 62812… → 62812…). */
    public static function normalize(string $phone): string
    {
        $d = preg_replace('/\D/', '', $phone) ?? '';
        if (str_starts_with($d, '0')) {
            $d = '62' . substr($d, 1);
        } elseif (str_starts_with($d, '8')) {
            $d = '62' . $d;
        }

        return $d;
    }

    /** 0812****1234 */
    public static function mask(string $phone): string
    {
        $d = self::normalize($phone);
        $local = str_starts_with($d, '62') ? '0' . substr($d, 2) : $d;
        if (strlen($local) < 8) {
            return str_repeat('*', strlen($local));
        }

        return substr($local, 0, 4) . str_repeat('*', strlen($local) - 8) . substr($local, -4);
    }

    public static function hmac(string $phone, string $keyHex): string
    {
        return Hmac::of('phone', self::normalize($phone), $keyHex);
    }
}
