<?php

declare(strict_types=1);

namespace MotoGuard\Domain;

/**
 * Verifikasi penyewa R1–R3 (murni, tanpa DB).
 *  R1: NIK valid + selfie dicentang petugas → gagal = ditolak. Tgl lahir/gender beda dengan NIK → perlu_cek_manual.
 *  R2: no HP sudah dipakai identitas lain → perlu_cek_manual; NIK sudah terdaftar → ditolak.
 *  R3: NIK/no HP milik penyewa blacklist → ditolak.
 */
final class RenterCheck
{
    public const LOLOS = 'lolos';
    public const CEK_MANUAL = 'perlu_cek_manual';
    public const DITOLAK = 'ditolak';

    /**
     * @param array{valid: bool, checks: list<array{key: string, ok: bool, message: string, warn?: bool}>} $nik hasil Nik::check
     * @param list<array{code: string, name: string, blacklisted: bool, same_nik: bool, same_phone: bool}> $matches penyewa lain dengan NIK/HP sama
     *
     * @return array{result: string, rules: list<array{rule: string, title: string, ok: bool, checks: list<array{key: string, ok: bool, message: string, warn?: bool}>}>}
     */
    public static function evaluate(array $nik, bool $selfie, array $matches): array
    {
        $r1 = $nik['checks'];
        $r1[] = ['key' => 'selfie', 'ok' => $selfie, 'message' => $selfie
            ? 'Petugas menyatakan wajah penyewa cocok dengan KTP.'
            : 'Cocokkan wajah penyewa dengan foto KTP, lalu centang konfirmasinya.'];
        $r1ok = $nik['valid'] && $selfie;
        $r1warn = array_filter($r1, static fn(array $c): bool => isset($c['warn'])) !== [];

        $r2 = [];
        $r3 = [];
        foreach ($matches as $m) {
            $what = self::what($m);
            $who = $m['code'] . ' (' . $m['name'] . ')';
            if ($m['blacklisted']) {
                $r3[] = ['key' => 'blacklist', 'ok' => false, 'message' => "{$what} sama dengan penyewa blacklist {$who}."];
            } else {
                $r2[] = ['key' => 'duplikat', 'ok' => false, 'message' => "{$what} sudah dipakai {$who}."];
            }
        }
        $r2ok = $r2 === [];
        $r3ok = $r3 === [];
        if ($r2ok) {
            $r2[] = ['key' => 'duplikat', 'ok' => true, 'message' => 'NIK dan no HP belum dipakai identitas lain.'];
        }
        if ($r3ok) {
            $r3[] = ['key' => 'blacklist', 'ok' => true, 'message' => 'Tidak cocok dengan penyewa blacklist.'];
        }

        // NIK yang sudah terdaftar tidak boleh didaftarkan dua kali.
        $sameNik = in_array(true, array_column($matches, 'same_nik'), true);
        $result = !$r1ok || !$r3ok || $sameNik ? self::DITOLAK : (!$r2ok || $r1warn ? self::CEK_MANUAL : self::LOLOS);

        return ['result' => $result, 'rules' => [
            ['rule' => 'R1', 'title' => 'Identitas valid', 'ok' => $r1ok, 'checks' => $r1] + ($r1ok && $r1warn ? ['warn' => true] : []),
            ['rule' => 'R2', 'title' => 'Tidak ada identitas ganda', 'ok' => $r2ok, 'checks' => $r2],
            ['rule' => 'R3', 'title' => 'Bukan penyewa blacklist', 'ok' => $r3ok, 'checks' => $r3],
        ]];
    }

    /**
     * Kalimat ringkas untuk kolom catatan verifikasi.
     *
     * @param array{result: string, rules: list<array{rule: string, title: string, ok: bool, checks: list<array{key: string, ok: bool, message: string, warn?: bool}>}>} $eval
     */
    public static function note(array $eval): ?string
    {
        $bad = [];
        foreach ($eval['rules'] as $r) {
            foreach ($r['checks'] as $c) {
                if (!$c['ok']) {
                    $bad[] = $c['message'] . " ({$r['rule']})";
                }
            }
        }

        return $bad === [] ? null : mb_substr(implode(' ', $bad), 0, 500);
    }

    /** @param array{same_nik: bool, same_phone: bool} $m */
    private static function what(array $m): string
    {
        return match (true) {
            $m['same_nik'] && $m['same_phone'] => 'NIK dan no HP',
            $m['same_nik'] => 'NIK',
            default => 'No HP',
        };
    }
}
