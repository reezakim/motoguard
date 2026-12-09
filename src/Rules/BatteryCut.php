<?php

declare(strict_types=1);

namespace MotoGuard\Rules;

/** Aki/daya GPS dicabut: tidak mengisi dan baterai turun ≥ 30 poin dari paket sebelumnya. */
final class BatteryCut
{
    public const DROP = 30;

    public static function detect(?int $prevBattery, ?int $battery, ?bool $charging): bool
    {
        return $charging === false && $prevBattery !== null && $battery !== null && $prevBattery - $battery >= self::DROP;
    }
}
