<?php

declare(strict_types=1);

namespace MotoGuard\Domain;

final class Hmac
{
    public static function of(string $purpose, string $value, string $keyHex): string
    {
        $key = ctype_xdigit($keyHex) && strlen($keyHex) >= 32 ? (string) hex2bin($keyHex) : '';
        if ($key === '') {
            throw new \InvalidArgumentException('APP_KEY harus hex minimal 16 byte');
        }

        return hash_hmac('sha256', $purpose . ':' . $value, $key);
    }
}
