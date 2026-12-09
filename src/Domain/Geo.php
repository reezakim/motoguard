<?php

declare(strict_types=1);

namespace MotoGuard\Domain;

/**
 * Geometri murni. Titik = [lat, lng] (derajat). Poligon mengikuti GeoJSON: ring berisi [lng, lat].
 * Jarak dalam meter.
 */
final class Geo
{
    public const EARTH_R = 6_371_008.8;

    /** Jarak lingkaran besar (haversine), meter. */
    public static function haversine(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $p1 = deg2rad($lat1);
        $p2 = deg2rad($lat2);
        $dp = $p2 - $p1;
        $dl = deg2rad($lng2 - $lng1);
        $a = sin($dp / 2) ** 2 + cos($p1) * cos($p2) * sin($dl / 2) ** 2;

        return 2 * self::EARTH_R * asin(min(1.0, sqrt($a)));
    }

    /** Arah awal dari titik 1 ke titik 2, derajat 0–360 (0 = utara, searah jarum jam). */
    public static function bearing(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $p1 = deg2rad($lat1);
        $p2 = deg2rad($lat2);
        $dl = deg2rad($lng2 - $lng1);
        $y = sin($dl) * cos($p2);
        $x = cos($p1) * sin($p2) - sin($p1) * cos($p2) * cos($dl);

        return fmod(rad2deg(atan2($y, $x)) + 360.0, 360.0);
    }

    /** Selisih sudut terkecil antara dua arah, 0–180. */
    public static function angleDiff(float $a, float $b): float
    {
        $d = fmod(abs($a - $b), 360.0);

        return $d > 180 ? 360 - $d : $d;
    }

    /**
     * Titik di dalam Polygon/MultiPolygon GeoJSON (ray casting; lubang dihormati).
     *
     * @param array<string, mixed> $geometry {type, coordinates}
     */
    public static function pointInPolygon(float $lat, float $lng, array $geometry): bool
    {
        foreach (self::polygons($geometry) as $rings) {
            if (!self::inRing($lat, $lng, $rings[0])) {
                continue;
            }
            $inHole = false;
            foreach (array_slice($rings, 1) as $hole) {
                if (self::inRing($lat, $lng, $hole)) {
                    $inHole = true;
                    break;
                }
            }
            if (!$inHole) {
                return true;
            }
        }

        return false;
    }

    /**
     * Jarak titik ke tepi poligon terdekat (meter); 0 bila di dalam.
     *
     * @param array<string, mixed> $geometry
     */
    public static function distanceToPolygon(float $lat, float $lng, array $geometry): float
    {
        if (self::pointInPolygon($lat, $lng, $geometry)) {
            return 0.0;
        }
        $best = INF;
        foreach (self::polygons($geometry) as $rings) {
            foreach ($rings as $ring) {
                $n = count($ring);
                for ($i = 0; $i < $n - 1; ++$i) {
                    $best = min($best, self::distanceToSegment(
                        $lat,
                        $lng,
                        (float) $ring[$i][1],
                        (float) $ring[$i][0],
                        (float) $ring[$i + 1][1],
                        (float) $ring[$i + 1][0],
                    ));
                }
            }
        }

        return $best;
    }

    /** Jarak titik P ke segmen AB (proyeksi equirectangular lokal; akurat untuk skala kota). */
    public static function distanceToSegment(float $lat, float $lng, float $aLat, float $aLng, float $bLat, float $bLng): float
    {
        $k = cos(deg2rad($lat));
        $ax = ($aLng - $lng) * $k;
        $ay = $aLat - $lat;
        $bx = ($bLng - $lng) * $k;
        $by = $bLat - $lat;
        $dx = $bx - $ax;
        $dy = $by - $ay;
        $len2 = $dx * $dx + $dy * $dy;
        $t = $len2 > 0 ? max(0.0, min(1.0, -($ax * $dx + $ay * $dy) / $len2)) : 0.0;
        $px = $ax + $t * $dx;
        $py = $ay + $t * $dy;

        return deg2rad(sqrt($px * $px + $py * $py)) * self::EARTH_R;
    }

    /**
     * Panjang kumulatif polyline.
     *
     * @param list<array{0: float, 1: float}> $line titik [lat, lng]
     *
     * @return list<float> jarak dari awal ke tiap titik
     */
    public static function cumulative(array $line): array
    {
        $acc = [0.0];
        for ($i = 1, $n = count($line); $i < $n; ++$i) {
            $acc[] = $acc[$i - 1] + self::haversine($line[$i - 1][0], $line[$i - 1][1], $line[$i][0], $line[$i][1]);
        }

        return $acc;
    }

    /**
     * Titik pada jarak $dist (meter) dari awal polyline (dijepit ke [0, panjang]).
     *
     * @param list<array{0: float, 1: float}> $line
     * @param list<float>|null $cum hasil cumulative() (opsional, untuk efisiensi)
     *
     * @return array{lat: float, lng: float, bearing: float, segment: int}
     */
    public static function along(array $line, float $dist, ?array $cum = null): array
    {
        $cum ??= self::cumulative($line);
        $n = count($line);
        if ($n === 0) {
            throw new \InvalidArgumentException('Polyline kosong');
        }
        if ($n === 1) {
            return ['lat' => $line[0][0], 'lng' => $line[0][1], 'bearing' => 0.0, 'segment' => 0];
        }
        $dist = max(0.0, min($dist, $cum[$n - 1]));
        // Cari segmen (biner): cum[i] <= dist <= cum[i+1]
        $lo = 0;
        $hi = $n - 2;
        while ($lo < $hi) {
            $mid = intdiv($lo + $hi + 1, 2);
            if ($cum[$mid] <= $dist) {
                $lo = $mid;
            } else {
                $hi = $mid - 1;
            }
        }
        $i = $lo;
        $segLen = $cum[$i + 1] - $cum[$i];
        $t = $segLen > 0 ? ($dist - $cum[$i]) / $segLen : 0.0;
        [$aLat, $aLng] = $line[$i];
        [$bLat, $bLng] = $line[$i + 1];

        return [
            'lat' => $aLat + ($bLat - $aLat) * $t,
            'lng' => $aLng + ($bLng - $aLng) * $t,
            'bearing' => self::bearing($aLat, $aLng, $bLat, $bLng),
            'segment' => $i,
        ];
    }

    /**
     * Geser titik sejauh meter ke arah bearing (untuk jitter/offset kecil).
     *
     * @return array{0: float, 1: float} [lat, lng]
     */
    public static function offset(float $lat, float $lng, float $meters, float $bearingDeg): array
    {
        $d = $meters / self::EARTH_R;
        $b = deg2rad($bearingDeg);
        $p1 = deg2rad($lat);
        $l1 = deg2rad($lng);
        $p2 = asin(sin($p1) * cos($d) + cos($p1) * sin($d) * cos($b));
        $l2 = $l1 + atan2(sin($b) * sin($d) * cos($p1), cos($d) - sin($p1) * sin($p2));

        return [rad2deg($p2), rad2deg($l2)];
    }

    /**
     * @param array<string, mixed> $geometry
     *
     * @return list<list<list<array{0: float, 1: float}>>> daftar poligon → ring → [lng, lat]
     */
    private static function polygons(array $geometry): array
    {
        $coords = $geometry['coordinates'] ?? [];

        return match ($geometry['type'] ?? '') {
            'Polygon' => [$coords],
            'MultiPolygon' => $coords,
            default => throw new \InvalidArgumentException('Geometri harus Polygon/MultiPolygon'),
        };
    }

    /** @param list<array{0: float, 1: float}> $ring [lng, lat] */
    private static function inRing(float $lat, float $lng, array $ring): bool
    {
        $inside = false;
        $n = count($ring);
        for ($i = 0, $j = $n - 1; $i < $n; $j = $i++) {
            $xi = (float) $ring[$i][0];
            $yi = (float) $ring[$i][1];
            $xj = (float) $ring[$j][0];
            $yj = (float) $ring[$j][1];
            if (($yi > $lat) !== ($yj > $lat)
                && $lng < ($xj - $xi) * ($lat - $yi) / ($yj - $yi) + $xi) {
                $inside = !$inside;
            }
        }

        return $inside;
    }
}
