<?php

declare(strict_types=1);

namespace MotoGuard\Security;

use MotoGuard\Http\HttpException;

/**
 * Validasi ketat & re-encode gambar dokumen (JPEG/PNG/WebP) menggunakan GD untuk membuang EXIF/metadata.
 * - Menolak ukuran > 5 MB, file kosong, ekstensi ganda, SVG/HTML/PDF/ZIP/script, dan MIME palsu.
 * - Tidak pernah fallback menyimpan file mentah apabila decode/re-encode GD gagal.
 */
final class ImageSanitizer
{
    public const MAX_BYTES = 5 * 1024 * 1024;
    public const MAX_DIMENSION = 6000;

    private const ALLOWED_EXT = ['jpg', 'jpeg', 'png', 'webp'];
    private const ALLOWED_MIME = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    /**
     * @return array{bytes: string, mime: string, ext: string}
     */
    public static function sanitize(string $rawBytes, string $originalFilename): array
    {
        $size = strlen($rawBytes);
        if ($size === 0) {
            throw HttpException::validation(['file' => 'Berkas kosong.']);
        }
        if ($size > self::MAX_BYTES) {
            throw HttpException::validation(['file' => 'Ukuran berkas melebihi batas maksimum 5 MB.']);
        }

        // Validasi nama berkas: tolak ekstensi ganda dan ekstensi di luar allowlist.
        $base = basename(str_replace('\\', '/', $originalFilename));
        if ($base === '' || str_contains($base, "\0")) {
            throw HttpException::validation(['file' => 'Nama berkas tidak valid.']);
        }
        $parts = explode('.', $base);
        if (count($parts) !== 2) {
            throw HttpException::validation(['file' => 'Nama berkas tidak boleh menggunakan ekstensi ganda dan harus memiliki ekstensi gambar yang valid.']);
        }
        $ext = strtolower($parts[1]);
        if (!in_array($ext, self::ALLOWED_EXT, true)) {
            throw HttpException::validation(['file' => 'Format berkas tidak diizinkan. Gunakan JPG, PNG, atau WebP.']);
        }

        // Periksa magic bytes + finfo (abaikan Content-Type dari browser).
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $detectedMime = (string) $finfo->buffer($rawBytes);
        if (!isset(self::ALLOWED_MIME[$detectedMime])) {
            throw HttpException::validation(['file' => 'Isi berkas bukan gambar JPEG, PNG, atau WebP yang valid.']);
        }
        if (!self::matchesMagicBytes($rawBytes, $detectedMime)) {
            throw HttpException::validation(['file' => 'Signature/magic bytes berkas tidak cocok dengan tipe gambar.']);
        }

        // Wajib GD untuk decode & re-encode guna membuang EXIF/metadata; gagal tertutup bila tidak tersedia.
        if (!extension_loaded('gd')) {
            throw new CryptoException('Ekstensi GD tidak tersedia untuk pemrosesan gambar yang aman.');
        }

        $info = @getimagesizefromstring($rawBytes);
        if (!is_array($info) || $info[0] <= 0 || $info[1] <= 0) {
            throw HttpException::validation(['file' => 'Berkas gambar rusak atau tidak dapat dibaca.']);
        }
        if ($info[0] > self::MAX_DIMENSION || $info[1] > self::MAX_DIMENSION) {
            throw HttpException::validation(['file' => 'Resolusi gambar terlalu besar (maksimal 6000x6000 piksel).']);
        }

        $img = @imagecreatefromstring($rawBytes);
        if (!$img instanceof \GdImage) {
            throw HttpException::validation(['file' => 'Berkas gambar tidak valid atau korup.']);
        }

        ob_start();
        $ok = match ($detectedMime) {
            'image/jpeg' => imagejpeg($img, null, 88),
            'image/png' => imagepng($img, null, 6),
            'image/webp' => function_exists('imagewebp') ? imagewebp($img, null, 88) : false,
        };
        $clean = ob_get_clean();

        if (!$ok || !is_string($clean) || $clean === '') {
            throw HttpException::validation(['file' => 'Gagal memproses ulang gambar secara aman.']);
        }

        return [
            'bytes' => $clean,
            'mime' => $detectedMime,
            'ext' => self::ALLOWED_MIME[$detectedMime],
        ];
    }

    private static function matchesMagicBytes(string $bytes, string $mime): bool
    {
        return match ($mime) {
            'image/jpeg' => strlen($bytes) >= 3 && substr($bytes, 0, 3) === "\xFF\xD8\xFF",
            'image/png' => strlen($bytes) >= 8 && substr($bytes, 0, 8) === "\x89PNG\r\n\x1A\n",
            'image/webp' => strlen($bytes) >= 12 && substr($bytes, 0, 4) === 'RIFF' && substr($bytes, 8, 4) === 'WEBP',
            default => false,
        };
    }
}
