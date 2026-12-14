<?php

declare(strict_types=1);

namespace MotoGuard\Domain;

/** Label manusiawi untuk risk_events.kind (poin di Domain/RiskScore, S4-07). */
final class RiskLabels
{
    public const LABELS = [
        'telat' => 'Terlambat mengembalikan',
        'telat_lama' => 'Terlambat lebih dari 1 hari',
        'luar_zona' => 'Keluar zona sewa',
        'ngebut' => 'Ngebut berulang',
        'sinyal_hilang' => 'Sinyal GPS hilang saat disewa',
        'aki_dicabut' => 'Aki/GPS dicabut',
        'curiga_dicuri' => 'Pola pelarian (curiga dicuri)',
        'mesin_dimatikan' => 'Mesin dimatikan (legacy)',
        'bayar_kurang' => 'Pembayaran belum lunas',
        'kerusakan_unit' => 'Kerusakan unit / kelengkapan hilang',
        'pelanggaran_manual' => 'Pelanggaran operasional (catatan petugas)',
    ];

    public static function label(string $kind): string
    {
        return self::LABELS[$kind] ?? ucfirst(str_replace('_', ' ', $kind));
    }
}
