<?php

declare(strict_types=1);

namespace MotoGuard\Rules;

/**
 * Pola pelarian (kuis CT): sinyal hilang + (terakhir di luar zona ATAU menjauh dari garasi)
 * + (≤ 2 jam ke jatuh tempo, sudah lewat, ATAU aki baru dicabut) → curiga dicuri (kritis).
 */
final class TheftPattern
{
    public const DUE_WINDOW_SEC = 7200;
    public const AWAY_MIN_M = 300;

    /** Menjauh: jarak ke garasi bertambah ≥ 300 m antara dua posisi terakhir yang berjarak waktu. */
    public static function movingAway(?float $distBefore, ?float $distLast): bool
    {
        return $distBefore !== null && $distLast !== null && $distLast - $distBefore >= self::AWAY_MIN_M;
    }

    public static function dueSoon(\DateTimeImmutable $endAt, \DateTimeImmutable $now): bool
    {
        return $endAt->getTimestamp() - $now->getTimestamp() <= self::DUE_WINDOW_SEC;
    }

    public static function matches(bool $signalLost, bool $outOfZone, bool $movingAway, bool $dueSoonOrLate, bool $batteryCutRecent): bool
    {
        return $signalLost && ($outOfZone || $movingAway) && ($dueSoonOrLate || $batteryCutRecent);
    }
}
