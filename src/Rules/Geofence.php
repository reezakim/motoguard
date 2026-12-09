<?php

declare(strict_types=1);

namespace MotoGuard\Rules;

use MotoGuard\Domain\Geo;

/** R4: keluar/masuk zona sewa. Keluar baru dihitung bila ≥ 30 m di luar batas (hindari GPS memantul di tepi). */
final class Geofence
{
    public const EXIT_MARGIN_M = 30;

    /**
     * @param array<string, mixed> $geometry GeoJSON Polygon/MultiPolygon
     *
     * @return array{in_zone: bool, event: 'exit'|'return'|null, distance_m: float}
     */
    public static function evaluate(bool $wasInZone, float $lat, float $lng, array $geometry): array
    {
        $d = Geo::distanceToPolygon($lat, $lng, $geometry);
        if ($wasInZone && $d >= self::EXIT_MARGIN_M) {
            return ['in_zone' => false, 'event' => 'exit', 'distance_m' => $d];
        }
        if (!$wasInZone && $d === 0.0) {
            return ['in_zone' => true, 'event' => 'return', 'distance_m' => 0.0];
        }

        return ['in_zone' => $wasInZone, 'event' => null, 'distance_m' => $d];
    }
}
