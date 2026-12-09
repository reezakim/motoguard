<?php

declare(strict_types=1);

namespace MotoGuard\Rules;

/**
 * Ngebut: ≥ 3 paket berturut > batas. Alert sekali per kejadian (saat hitungan mencapai 3),
 * dengan jeda 2 menit sejak alert ngebut terakhir unit itu.
 */
final class Overspeed
{
    public const MIN_PACKETS = 3;
    public const DEBOUNCE_SEC = 120;

    /** @return array{count: int, active: bool, alert: bool} */
    public static function next(int $count, int $speedKmh, int $limitKmh, ?\DateTimeImmutable $lastAlertAt, \DateTimeImmutable $now): array
    {
        $count = $speedKmh > $limitKmh ? min($count + 1, 999) : 0;
        $active = $count >= self::MIN_PACKETS;
        $alert = $count === self::MIN_PACKETS
            && ($lastAlertAt === null || $now->getTimestamp() - $lastAlertAt->getTimestamp() >= self::DEBOUNCE_SEC);

        return ['count' => $count, 'active' => $active, 'alert' => $alert];
    }
}
