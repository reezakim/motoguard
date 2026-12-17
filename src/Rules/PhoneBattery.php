<?php

declare(strict_types=1);

namespace MotoGuard\Rules;

/** Baterai HP penyewa rendah: di bawah ambang dan tidak diisi, sekali per penurunan. */
final class PhoneBattery
{
    public const LOW_PCT = 15;

    public static function shouldAlert(?int $previous, ?int $battery, ?bool $charging, bool $alertedBefore): bool
    {
        if ($battery === null || $battery >= self::LOW_PCT || $charging === true) {
            return false;
        }

        return !$alertedBefore || $previous === null || $previous >= self::LOW_PCT;
    }
}
