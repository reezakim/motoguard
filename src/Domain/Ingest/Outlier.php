<?php

declare(strict_types=1);

namespace MotoGuard\Domain\Ingest;

use MotoGuard\Domain\Geo;

/** Lompatan mustahil: > 200 km/j antar titik (abaikan perpindahan < 100 m agar jitter tidak memicu). */
final class Outlier
{
    public const MAX_KMH = 200;
    public const MIN_JUMP_M = 100;

    public static function impliedKmh(float $lat1, float $lng1, \DateTimeImmutable $t1, Packet $p): ?float
    {
        $dt = ((float) $p->recordedAt->format('U.v')) - ((float) $t1->format('U.v'));
        if ($dt <= 0) {
            return null;
        }

        return Geo::haversine($lat1, $lng1, $p->lat, $p->lng) / $dt * 3.6;
    }

    public static function isOutlier(float $lat1, float $lng1, \DateTimeImmutable $t1, Packet $p): bool
    {
        if (Geo::haversine($lat1, $lng1, $p->lat, $p->lng) < self::MIN_JUMP_M) {
            return false;
        }
        $kmh = self::impliedKmh($lat1, $lng1, $t1, $p);

        return $kmh !== null && $kmh > self::MAX_KMH;
    }
}
