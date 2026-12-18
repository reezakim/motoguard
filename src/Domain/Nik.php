<?php

declare(strict_types=1);

namespace MotoGuard\Domain;

/** NIK: disimpan sebagai HMAC (untuk deteksi duplikat R2) + versi tersamar. Tidak pernah utuh. */
final class Nik
{
    /** Kode provinsi Kemendagri (2 digit pertama NIK). */
    public const PROVINCES = [
        11 => 'Aceh', 12 => 'Sumatera Utara', 13 => 'Sumatera Barat', 14 => 'Riau', 15 => 'Jambi',
        16 => 'Sumatera Selatan', 17 => 'Bengkulu', 18 => 'Lampung', 19 => 'Kepulauan Bangka Belitung',
        21 => 'Kepulauan Riau', 31 => 'DKI Jakarta', 32 => 'Jawa Barat', 33 => 'Jawa Tengah', 34 => 'DI Yogyakarta',
        35 => 'Jawa Timur', 36 => 'Banten', 51 => 'Bali', 52 => 'Nusa Tenggara Barat', 53 => 'Nusa Tenggara Timur',
        61 => 'Kalimantan Barat', 62 => 'Kalimantan Tengah', 63 => 'Kalimantan Selatan', 64 => 'Kalimantan Timur',
        65 => 'Kalimantan Utara', 71 => 'Sulawesi Utara', 72 => 'Sulawesi Tengah', 73 => 'Sulawesi Selatan',
        74 => 'Sulawesi Tenggara', 75 => 'Gorontalo', 76 => 'Sulawesi Barat', 81 => 'Maluku', 82 => 'Maluku Utara',
        91 => 'Papua', 92 => 'Papua Barat', 93 => 'Papua Selatan', 94 => 'Papua Tengah', 95 => 'Papua Pegunungan',
        96 => 'Papua Barat Daya',
    ];

    /**
     * R1 (bagian NIK): 16 digit, provinsi valid, digit 7–12 = tanggal lahir DDMMYY (perempuan DD+40) yang valid.
     * Beda tanggal lahir/jenis kelamin dengan isian hanya peringatan (`warn`): NIK asli kadang memang tidak
     * sama dengan data di KTP, jadi penyewa masuk cek manual, bukan ditolak.
     *
     * @return array{valid: bool, checks: list<array{key: string, ok: bool, message: string, warn?: bool}>}
     */
    public static function check(string $nik, ?string $birthDate, ?string $gender, ?\DateTimeImmutable $today = null): array
    {
        $n = self::normalize($nik);
        $checks = [];
        $add = static function (string $key, bool $ok, string $message, bool $soft = false) use (&$checks): void {
            $checks[] = ['key' => $key, 'ok' => $ok, 'message' => $message] + (!$ok && $soft ? ['warn' => true] : []);
        };
        $len = strlen($n);
        $add('panjang', $len === 16, $len === 16 ? 'NIK 16 digit.' : "NIK harus 16 digit, sekarang {$len}.");
        if ($len !== 16) {
            return ['valid' => false, 'checks' => $checks];
        }
        $prov = (int) substr($n, 0, 2);
        $add('provinsi', isset(self::PROVINCES[$prov]), isset(self::PROVINCES[$prov])
            ? 'Kode provinsi ' . sprintf('%02d', $prov) . ' = ' . self::PROVINCES[$prov] . '.'
            : 'Kode provinsi ' . sprintf('%02d', $prov) . ' tidak ada.');

        $decoded = self::birthFromNik($n, $today ?? new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
        $add('tanggal', $decoded !== null, $decoded !== null
            ? 'Digit 7–12 berisi tanggal lahir ' . $decoded['date']->format('d-m-Y') . '.'
            : 'Digit 7–12 bukan tanggal yang valid (' . substr($n, 6, 6) . ').');

        if ($decoded !== null) {
            $input = $birthDate !== null && $birthDate !== '' ? \DateTimeImmutable::createFromFormat('!Y-m-d', $birthDate) : false;
            $match = $input !== false && $input->format('Y-m-d') === $decoded['date']->format('Y-m-d');
            $add('cocok_lahir', $match, $match
                ? 'Tanggal lahir cocok dengan NIK.'
                : 'Tanggal lahir di NIK (' . $decoded['date']->format('d-m-Y') . ') beda dengan isian. Bisa terjadi pada NIK asli: cocokkan dengan KTP fisik.', true);
            $g = $gender === 'P' || $gender === 'L' ? $gender : null;
            $gOk = $g === $decoded['gender'];
            $add('gender', $gOk, $gOk
                ? 'Jenis kelamin cocok (' . ($g === 'P' ? 'perempuan, tanggal +40' : 'laki-laki') . ').'
                : 'NIK menunjukkan ' . ($decoded['gender'] === 'P' ? 'perempuan' : 'laki-laki') . ', beda dengan isian. Cocokkan dengan KTP fisik.', true);
        }
        $hardFail = array_filter($checks, static fn(array $c): bool => !$c['ok'] && !isset($c['warn']));

        return ['valid' => $hardFail === [], 'checks' => $checks];
    }

    /** @return array{date: \DateTimeImmutable, gender: string}|null */
    public static function birthFromNik(string $nik, \DateTimeImmutable $today): ?array
    {
        $n = self::normalize($nik);
        if (strlen($n) !== 16) {
            return null;
        }
        $dd = (int) substr($n, 6, 2);
        $mm = (int) substr($n, 8, 2);
        $yy = (int) substr($n, 10, 2);
        $gender = $dd > 40 ? 'P' : 'L';
        if ($dd > 40) {
            $dd -= 40;
        }
        $year = $yy <= ((int) $today->format('y')) ? 2000 + $yy : 1900 + $yy;
        if (!checkdate($mm, $dd, $year)) {
            return null;
        }

        return ['date' => new \DateTimeImmutable(sprintf('%04d-%02d-%02d', $year, $mm, $dd)), 'gender' => $gender];
    }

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
