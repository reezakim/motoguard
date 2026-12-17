<?php

declare(strict_types=1);

if (!function_exists('e')) {
    /** Escape untuk output HTML (teks & atribut). */
    function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}

if (!function_exists('icon')) {
    /** Ikon dari sprite Tabler: <svg><use href="#i-nama">. */
    function icon(string $name, string $class = ''): string
    {
        return '<svg class="icon ' . e($class) . '" aria-hidden="true"><use href="#i-' . e($name) . '"></use></svg>';
    }
}

if (!function_exists('rupiah')) {
    function rupiah(int|float|null $n): string
    {
        return 'Rp ' . number_format((float) ($n ?? 0), 0, ',', '.');
    }
}

if (!function_exists('wib')) {
    /** Waktu UTC (string DB / DateTime) → tampilan WIB. */
    function wib(string|\DateTimeInterface|null $t, string $format = 'd M Y H:i'): string
    {
        if ($t === null || $t === '') {
            return '-';
        }
        $dt = $t instanceof \DateTimeInterface
            ? \DateTimeImmutable::createFromInterface($t)
            : new \DateTimeImmutable($t, new \DateTimeZone('UTC'));

        $out = $dt->setTimezone(new \DateTimeZone('Asia/Jakarta'))->format($format);

        // Nama bulan Indonesia (format 'M').
        return str_contains($format, 'M')
            ? strtr($out, ['May' => 'Mei', 'Aug' => 'Agu', 'Oct' => 'Okt', 'Dec' => 'Des'])
            : $out;
    }
}

if (!function_exists('json_script')) {
    /** JSON aman untuk <script type="application/json">. */
    function json_script(mixed $data): string
    {
        return (string) json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
    }
}

if (!function_exists('asset')) {
    /**
     * /assets/x → /assets/v-<versi>/x. Versi berubah bila CSS/JS berubah, sehingga cache CDN (Cloudflare)
     * dan browser tidak menyajikan berkas lama setelah deploy. Apache membuang segmen versinya.
     */
    function asset(string $path): string
    {
        static $version = null;
        if (!str_starts_with($path, '/assets/')) {
            return $path;
        }
        if ($version === null) {
            $root = dirname(__DIR__) . '/public/assets';
            $stamp = '';
            foreach (array_merge(glob($root . '/css/*.css') ?: [], glob($root . '/js/*.js') ?: []) as $file) {
                $stamp .= basename($file) . filemtime($file) . ':' . filesize($file) . ';';
            }
            $version = substr(md5($stamp), 0, 8);
        }

        return '/assets/v-' . $version . substr($path, strlen('/assets'));
    }
}

if (!function_exists('sisa_waktu')) {
    /** "5 j 20 mnt" / "2 hari 3 j" dari selisih detik (dibulatkan ke bawah ke menit). */
    function sisa_waktu(int $seconds): string
    {
        $m = intdiv(abs($seconds), 60);
        if ($m >= 1440) {
            return intdiv($m, 1440) . ' hari ' . intdiv($m % 1440, 60) . ' j';
        }
        if ($m >= 60) {
            return intdiv($m, 60) . ' j ' . ($m % 60) . ' mnt';
        }

        return $m . ' mnt';
    }
}
