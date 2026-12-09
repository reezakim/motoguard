<?php

declare(strict_types=1);

namespace MotoGuard\Domain;

/** Biaya sewa (Rupiah, bilangan bulat). */
final class Fees
{
    /** R4: Rp 20.000/jam, dibulatkan ke atas per blok 15 menit. */
    public const ZONE_PER_HOUR = 20000;
    public const ZONE_BLOCK_MIN = 15;

    /** Hari sewa = durasi dibulatkan ke atas per 24 jam, minimal 1. */
    public static function days(\DateTimeImmutable $start, \DateTimeImmutable $end): int
    {
        return max(1, (int) ceil(max(0, $end->getTimestamp() - $start->getTimestamp()) / 86400));
    }

    public static function base(\DateTimeImmutable $start, \DateTimeImmutable $end, int $dailyRate): int
    {
        return self::days($start, $end) * $dailyRate;
    }

    /** R4: `ceil(menit/15) × 0,25 × 20.000` — 195 mnt → 65.000; 1 mnt → 5.000. */
    public static function zone(float $minutesOutside): int
    {
        if ($minutesOutside <= 0) {
            return 0;
        }
        $blocks = (int) ceil(round($minutesOutside, 6) / self::ZONE_BLOCK_MIN);

        return intdiv($blocks * self::ZONE_PER_HOUR * self::ZONE_BLOCK_MIN, 60);
    }

    /** Jam telat dibulatkan ke atas (toleransi 0). */
    public static function lateHours(\DateTimeImmutable $due, \DateTimeImmutable $returned): int
    {
        $sec = $returned->getTimestamp() - $due->getTimestamp();

        return $sec > 0 ? (int) ceil($sec / 3600) : 0;
    }

    /** Denda telat = tarif harian/24 per jam telat, dibulatkan ke atas per Rp 100. */
    public static function late(\DateTimeImmutable $due, \DateTimeImmutable $returned, int $dailyRate): int
    {
        return self::lateFor(self::lateHours($due, $returned), $dailyRate);
    }

    public static function lateFor(int $hours, int $dailyRate): int
    {
        return (int) (ceil($dailyRate * $hours / 24 / 100) * 100);
    }
}
