<?php

declare(strict_types=1);

namespace MotoGuard\Rules;

/** Status live unit dari flag-flag, urut prioritas (paling gawat menang). */
final class LiveState
{
    public const MOVING_MIN_KMH = 3;

    public static function motion(int $speedKmh, ?bool $ignition): string
    {
        // Berhenti dengan mesin hidup (lampu merah) tetap "bergerak".
        return $speedKmh >= self::MOVING_MIN_KMH || $ignition === true ? 'bergerak' : 'parkir';
    }

    public static function derive(bool $engineCut, bool $signalLost, bool $outOfZone, bool $overspeed, bool $late, string $motion): string
    {
        return match (true) {
            $engineCut => 'mesin_mati_paksa',
            $signalLost => 'sinyal_hilang',
            $outOfZone => 'luar_zona',
            $overspeed => 'ngebut',
            $late => 'telat',
            default => $motion,
        };
    }
}
