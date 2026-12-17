<?php

declare(strict_types=1);

namespace MotoGuard\Support;

use MotoGuard\Http\HttpException;
use MotoGuard\Security\CryptoException;
use MotoGuard\Security\ImageSanitizer;

/**
 * Foto motor: validasi + re-encode (EXIF terbuang), simpan dua versi WEBP (800 px dan thumb 240 px)
 * di PRIVATE_STORAGE_DIR/unit-photos, di luar webroot. Disajikan hanya lewat endpoint ber-auth.
 */
final class UnitPhoto
{
    public const MAX_BYTES = 3 * 1024 * 1024;
    public const SIZES = ['full' => 800, 'thumb' => 240];
    private const KEY_PATTERN = '/^[a-f0-9]{32}$/';

    private string $dir;

    public function __construct(?string $privateDir = null)
    {
        $base = $privateDir ?? (Env::get('PRIVATE_STORAGE_DIR', '/var/lib/motoguard/private') ?? '/var/lib/motoguard/private');
        $dir = rtrim($base, '/') . '/unit-photos';
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new CryptoException('Direktori foto motor tidak dapat dibuat.');
        }
        $publicDir = realpath(dirname(__DIR__, 2) . '/public');
        $resolved = realpath($dir);
        if ($resolved === false || ($publicDir !== false && str_starts_with($resolved, $publicDir))) {
            throw new CryptoException('Konfigurasi tidak aman: foto motor tidak boleh berada di dalam public/.');
        }
        $this->dir = $resolved;
    }

    /** @return string kunci baru untuk units.photo_path */
    public function store(string $rawBytes, string $originalName): string
    {
        if (strlen($rawBytes) > self::MAX_BYTES) {
            throw HttpException::validation(['photo' => 'Foto melebihi 3 MB. Perkecil dulu lalu coba lagi.']);
        }
        if (!function_exists('imagewebp')) {
            throw new CryptoException('GD tanpa dukungan WebP.');
        }
        $clean = ImageSanitizer::sanitize($rawBytes, $originalName === '' ? 'foto.jpg' : $originalName);
        $src = @imagecreatefromstring($clean['bytes']);
        if (!$src instanceof \GdImage) {
            throw HttpException::validation(['photo' => 'Foto tidak dapat dibaca.']);
        }
        $key = bin2hex(random_bytes(16));
        foreach (self::SIZES as $name => $max) {
            $out = self::resize($src, $max);
            ob_start();
            $ok = imagewebp($out, null, 82);
            $bytes = (string) ob_get_clean();
            if (!$ok || $bytes === '' || @file_put_contents($this->path($key, $name), $bytes) === false) {
                $this->delete($key);
                throw new CryptoException('Gagal menyimpan foto motor.');
            }
        }

        return $key;
    }

    /** @return string|null isi WEBP, null bila tidak ada */
    public function read(string $key, string $size): ?string
    {
        if (preg_match(self::KEY_PATTERN, $key) !== 1 || !isset(self::SIZES[$size])) {
            return null;
        }
        $p = $this->path($key, $size);
        $b = is_file($p) ? @file_get_contents($p) : false;

        return is_string($b) ? $b : null;
    }

    public function delete(string $key): void
    {
        if (preg_match(self::KEY_PATTERN, $key) !== 1) {
            return;
        }
        foreach (array_keys(self::SIZES) as $name) {
            @unlink($this->path($key, $name));
        }
    }

    private function path(string $key, string $size): string
    {
        return "{$this->dir}/{$key}-{$size}.webp";
    }

    /** Sisi terpanjang dibatasi $max; tidak diperbesar. */
    private static function resize(\GdImage $src, int $max): \GdImage
    {
        $w = imagesx($src);
        $h = imagesy($src);
        $scale = min(1.0, $max / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $dst = imagecreatetruecolor($nw, $nh);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);

        return $dst;
    }
}
