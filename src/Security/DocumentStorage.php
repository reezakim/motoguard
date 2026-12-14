<?php

declare(strict_types=1);

namespace MotoGuard\Security;

use MotoGuard\Support\Env;

/**
 * Penyimpanan file dokumen privat terenkripsi AES-256-GCM di luar webroot `public/`.
 * - Menggunakan `DOCUMENT_ENCRYPTION_KEY` (terpisah dari `APP_KEY` dan `DATA_ENCRYPTION_KEY`).
 * - Nama file acak dihasilkan server (`[a-f0-9]{48}.enc`), anti path-traversal.
 * - Verifikasi integritas SHA-256 ciphertext + tag autentikasi GCM saat pembacaan.
 */
final class DocumentStorage
{
    public const KEY_ENV = 'DOCUMENT_ENCRYPTION_KEY';
    public const CURRENT_KEY_VERSION = 1;
    private const KEY_PATTERN = '/^[a-f0-9]{48}\.enc$/';

    private string $baseDir;

    public function __construct(?string $baseDir = null)
    {
        $dir = $baseDir ?? (Env::get('PRIVATE_STORAGE_DIR', '/var/lib/motoguard/private') ?? '/var/lib/motoguard/private');
        $publicDir = realpath(dirname(__DIR__, 2) . '/public');
        if (!is_dir($dir)) {
            if (!@mkdir($dir, 0700, true) && !is_dir($dir)) {
                throw new CryptoException('Direktori private storage tidak dapat dibuat.');
            }
        }
        $resolved = realpath($dir);
        if ($resolved === false) {
            throw new CryptoException('Direktori private storage tidak valid.');
        }
        if ($publicDir !== false && ($resolved === $publicDir || str_starts_with($resolved, $publicDir . DIRECTORY_SEPARATOR))) {
            throw new CryptoException('Konfigurasi tidak aman: PRIVATE_STORAGE_DIR tidak boleh berada di dalam public/.');
        }
        $this->baseDir = $resolved;
    }

    public function baseDir(): string
    {
        return $this->baseDir;
    }

    public static function aad(int $renterId, string $docType, string $storageKey): string
    {
        return "renter_document:{$renterId}:{$docType}:{$storageKey}";
    }

    /**
     * Enkripsi dan simpan bytes dokumen secara atomik di private storage.
     *
     * @return array{storage_key: string, ciphertext_sha256: string, nonce: string, tag: string, file_size_bytes: int, key_version: int}
     */
    public function store(int $renterId, string $docType, string $plaintextBytes): array
    {
        $key = Crypto::keyFromEnv(self::KEY_ENV, self::CURRENT_KEY_VERSION);
        $storageKey = bin2hex(random_bytes(24)) . '.enc';
        $enc = Crypto::encrypt($plaintextBytes, $key, self::aad($renterId, $docType, $storageKey));

        $target = $this->pathFor($storageKey);
        $tmp = $target . '.tmp.' . bin2hex(random_bytes(6));
        try {
            if (@file_put_contents($tmp, $enc['ciphertext'], LOCK_EX) === false) {
                throw new CryptoException('Gagal menulis dokumen terenkripsi ke private storage.');
            }
            @chmod($tmp, 0600);
            if (!@rename($tmp, $target)) {
                throw new CryptoException('Gagal memfinalisasi dokumen terenkripsi.');
            }
            @chmod($target, 0600);
        } catch (\Throwable $e) {
            if (is_file($tmp)) {
                @unlink($tmp);
            }
            throw $e;
        }

        return [
            'storage_key' => $storageKey,
            'ciphertext_sha256' => hash('sha256', $enc['ciphertext']),
            'nonce' => $enc['nonce'],
            'tag' => $enc['tag'],
            'file_size_bytes' => strlen($plaintextBytes),
            'key_version' => self::CURRENT_KEY_VERSION,
        ];
    }

    /** Baca dan dekripsi dokumen dengan verifikasi SHA-256 + AES-GCM tag + AAD. */
    public function read(
        int $renterId,
        string $docType,
        string $storageKey,
        string $expectedSha256,
        string $nonce,
        string $tag,
        int $keyVersion = 1,
    ): string {
        $path = $this->pathFor($storageKey);
        if (!is_file($path)) {
            throw new CryptoException('Berkas terenkripsi tidak ditemukan di private storage.');
        }
        $ciphertext = @file_get_contents($path);
        if (!is_string($ciphertext)) {
            throw new CryptoException('Gagal membaca berkas terenkripsi.');
        }
        if (!hash_equals($expectedSha256, hash('sha256', $ciphertext))) {
            throw new CryptoException('Integritas ciphertext dokumen gagal diverifikasi.');
        }
        $key = Crypto::keyFromEnv(self::KEY_ENV, max(1, $keyVersion));

        return Crypto::decrypt($ciphertext, $nonce, $tag, $key, self::aad($renterId, $docType, $storageKey));
    }

    public function delete(string $storageKey): void
    {
        $path = $this->pathFor($storageKey);
        if (is_file($path)) {
            @unlink($path);
        }
    }

    private function pathFor(string $storageKey): string
    {
        if (preg_match(self::KEY_PATTERN, $storageKey) !== 1) {
            throw new CryptoException('Storage key dokumen tidak valid.');
        }

        return $this->baseDir . DIRECTORY_SEPARATOR . $storageKey;
    }
}
