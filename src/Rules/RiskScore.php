<?php

declare(strict_types=1);

namespace MotoGuard\Rules;

/**
 * R6: poin risiko per jenis pelanggaran (satu-satunya tempat konstanta poin).
 * Dihitung saat pengembalian; skor penyewa = jumlah semua poin; skor ≥ ambang → saran blacklist.
 */
final class RiskScore
{
    public const POINTS = [
        'telat' => 10,          // telat > 0 jam
        'telat_lama' => 25,     // telat > 24 jam (menggantikan 'telat')
        'luar_zona' => 15,      // pernah keluar zona sewa
        'ngebut' => 5,          // ada alert ngebut
        'sinyal_hilang' => 20,  // sinyal hilang saat disewa
        'aki_dicabut' => 30,    // aki/GPS dicabut
        'curiga_dicuri' => 40,  // pola pelarian
        'mesin_dimatikan' => 20, // legacy
        'bayar_kurang' => 10,   // belum lunas saat kembali
        'kerusakan_unit' => 20, // kerusakan berat / kelengkapan hilang saat pemeriksaan pengembalian
        'pelanggaran_manual' => 15, // pelanggaran operasional dicatat petugas beserta alasan
    ];
    public const BLACKLIST_THRESHOLD = 50;

    /**
     * R6 operasional (non-GPS): hanya dari keterlambatan timestamp, pembayaran, dan kondisi pengembalian.
     *
     * @return list<array{kind: string, points: int, source: string, reason: string}>
     */
    public static function eventsForOperationalReturn(int $lateHours, string $payment, string $condition = 'baik'): array
    {
        $events = [];
        if ($lateHours > 24) {
            $events[] = [
                'kind' => 'telat_lama',
                'points' => self::POINTS['telat_lama'],
                'source' => 'transaksi',
                'reason' => "Terlambat mengembalikan {$lateHours} jam (> 24 jam).",
            ];
        } elseif ($lateHours > 0) {
            $events[] = [
                'kind' => 'telat',
                'points' => self::POINTS['telat'],
                'source' => 'transaksi',
                'reason' => "Terlambat mengembalikan {$lateHours} jam.",
            ];
        }
        if ($payment !== 'lunas') {
            $events[] = [
                'kind' => 'bayar_kurang',
                'points' => self::POINTS['bayar_kurang'],
                'source' => 'transaksi',
                'reason' => 'Pembayaran belum lunas saat pengembalian.',
            ];
        }
        if (in_array($condition, ['rusak_berat', 'hilang_kelengkapan'], true)) {
            $events[] = [
                'kind' => 'kerusakan_unit',
                'points' => self::POINTS['kerusakan_unit'],
                'source' => 'manual_petugas',
                'reason' => $condition === 'rusak_berat'
                    ? 'Unit dikembalikan dalam kondisi rusak berat.'
                    : 'Kelengkapan unit berkurang/hilang saat pengembalian.',
            ];
        }

        return $events;
    }

    /**
     * @param array<string, int> $alertCounts jumlah alert per tipe untuk transaksi ini
     *
     * @return list<array{kind: string, points: int}>
     */
    public static function eventsForReturn(int $lateHours, float $zoneMinutes, array $alertCounts, string $payment): array
    {
        $kinds = [];
        if ($lateHours > 24) {
            $kinds[] = 'telat_lama';
        } elseif ($lateHours > 0) {
            $kinds[] = 'telat';
        }
        if ($zoneMinutes > 0 || ($alertCounts['geofence_exit'] ?? 0) > 0) {
            $kinds[] = 'luar_zona';
        }
        $map = ['overspeed' => 'ngebut', 'signal_lost' => 'sinyal_hilang', 'battery_cut' => 'aki_dicabut',
            'theft_suspect' => 'curiga_dicuri', 'engine_cut' => 'mesin_dimatikan'];
        foreach ($map as $type => $kind) {
            if (($alertCounts[$type] ?? 0) > 0) {
                $kinds[] = $kind;
            }
        }
        if ($payment !== 'lunas') {
            $kinds[] = 'bayar_kurang';
        }

        return array_map(static fn(string $k): array => ['kind' => $k, 'points' => self::POINTS[$k]], $kinds);
    }

    public static function suggestBlacklist(int $score): bool
    {
        return $score >= self::BLACKLIST_THRESHOLD;
    }
}
