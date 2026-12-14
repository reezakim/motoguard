<?php

declare(strict_types=1);

namespace MotoGuard\Security;

use MotoGuard\Support\Env;

/**
 * Enkripsi terautentikasi AES-256-GCM melalui ekstensi OpenSSL PHP.
 * - Kunci 256-bit (64 karakter hex) terpisah dari APP_KEY (HMAC).
 * - Nonce acak 12 byte unik per operasi; tag autentikasi 16 byte; AAD wajib mengikat tipe & pemilik record.
 * - Fail-closed: bila ekstensi/kunci hilang, tidak valid, atau tag/AAD salah → CryptoException (tidak pernah fallback plaintext).
 */
final class Crypto
{
    public const CIPHER = 'aes-256-gcm';
    public const NONCE_BYTES = 12;
    public const TAG_BYTES = 16;
    public const KEY_BYTES = 32;

    /**
     * Ambil kunci 32 byte mentah dari environment variable (hex 64 karakter).
     * Mendukung rotasi versi kunci via `<ENV_NAME>_V<version>` (default versi 1 = `<ENV_NAME>`).
     */
    public static function keyFromEnv(string $envName, int $version = 1): string
    {
        if (!extension_loaded('openssl')) {
            throw new CryptoException('Ekstensi PHP openssl tidak aktif.');
        }
        $var = $version > 1 ? "{$envName}_V{$version}" : $envName;
        $hex = Env::get($var);
        if ($hex === null || trim($hex) === '') {
            throw new CryptoException("Kunci enkripsi {$var} belum dikonfigurasi.");
        }
        $hex = trim($hex);
        if (strlen($hex) !== self::KEY_BYTES * 2 || !ctype_xdigit($hex)) {
            throw new CryptoException("Format kunci {$var} tidak valid (wajib 64 karakter hex / 256-bit).");
        }
        $bin = hex2bin($hex);
        if ($bin === false || strlen($bin) !== self::KEY_BYTES) {
            throw new CryptoException("Gagal mendekode kunci {$var}.");
        }

        return $bin;
    }

    /**
     * @return array{ciphertext: string, nonce: string, tag: string}
     */
    public static function encrypt(string $plaintext, string $rawKey, string $aad): array
    {
        if (strlen($rawKey) !== self::KEY_BYTES) {
            throw new CryptoException('Panjang kunci enkripsi harus tepat 32 byte.');
        }
        if ($aad === '') {
            throw new CryptoException('AAD wajib diisi untuk mengikat konteks ciphertext.');
        }
        $nonce = random_bytes(self::NONCE_BYTES);
        $tag = '';
        $ciphertext = openssl_encrypt(
            $plaintext,
            self::CIPHER,
            $rawKey,
            OPENSSL_RAW_DATA,
            $nonce,
            $tag,
            $aad,
            self::TAG_BYTES,
        );
        if (!is_string($ciphertext) || strlen($tag) !== self::TAG_BYTES) {
            throw new CryptoException('Operasi enkripsi AES-256-GCM gagal.');
        }

        return [
            'ciphertext' => $ciphertext,
            'nonce' => $nonce,
            'tag' => $tag,
        ];
    }

    public static function decrypt(string $ciphertext, string $nonce, string $tag, string $rawKey, string $aad): string
    {
        if (strlen($rawKey) !== self::KEY_BYTES) {
            throw new CryptoException('Panjang kunci dekripsi harus tepat 32 byte.');
        }
        if (strlen($nonce) !== self::NONCE_BYTES || strlen($tag) !== self::TAG_BYTES) {
            throw new CryptoException('Nonce atau tag autentikasi tidak valid.');
        }
        if ($aad === '') {
            throw new CryptoException('AAD wajib diisi untuk dekripsi.');
        }
        $plain = openssl_decrypt(
            $ciphertext,
            self::CIPHER,
            $rawKey,
            OPENSSL_RAW_DATA,
            $nonce,
            $tag,
            $aad,
        );
        if (!is_string($plain)) {
            throw new CryptoException('Dekripsi gagal: ciphertext rusak, kunci salah, atau AAD tidak cocok.');
        }

        return $plain;
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array{ciphertext: string, nonce: string, tag: string}
     */
    public static function encryptJson(array $payload, string $rawKey, string $aad): array
    {
        try {
            $json = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new CryptoException('Gagal serialisasi payload JSON untuk enkripsi.', 0, $e);
        }

        return self::encrypt($json, $rawKey, $aad);
    }

    /** @return array<string, mixed> */
    public static function decryptJson(string $ciphertext, string $nonce, string $tag, string $rawKey, string $aad): array
    {
        $json = self::decrypt($ciphertext, $nonce, $tag, $rawKey, $aad);
        try {
            $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new CryptoException('Payload terdekripsi bukan JSON valid.', 0, $e);
        }
        if (!is_array($data)) {
            throw new CryptoException('Payload terdekripsi harus berupa objek JSON.');
        }

        return $data;
    }
}
