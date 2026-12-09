<?php

declare(strict_types=1);

namespace MotoGuard\Sim;

use MotoGuard\Domain\Geo;

/** Polyline [lat, lng] dengan jarak kumulatif; titik duplikat berurutan dibuang. */
final class Route
{
    /** @var list<array{0: float, 1: float}> */
    public readonly array $line;

    /** @var list<float> */
    public readonly array $cum;
    public readonly float $length;

    /** @param list<array{0: float, 1: float}> $line */
    public function __construct(public readonly string $name, array $line)
    {
        $clean = [];
        foreach ($line as $p) {
            $last = $clean[count($clean) - 1] ?? null;
            if ($last === null || Geo::haversine($last[0], $last[1], $p[0], $p[1]) > 0.5) {
                $clean[] = [(float) $p[0], (float) $p[1]];
            }
        }
        if (count($clean) < 2) {
            $clean[] = $clean[0] ?? throw new \InvalidArgumentException("Rute {$name} kosong");
        }
        $this->line = $clean;
        $this->cum = Geo::cumulative($clean);
        $this->length = $this->cum[count($this->cum) - 1];
    }

    /** Garis lurus (penghubung antar rute). */
    public static function straight(string $name, float $lat1, float $lng1, float $lat2, float $lng2): self
    {
        return new self($name, [[$lat1, $lng1], [$lat2, $lng2]]);
    }

    /** @return array{lat: float, lng: float, bearing: float, segment: int} */
    public function at(float $dist): array
    {
        return Geo::along($this->line, $dist, $this->cum);
    }

    /** @return array{0: float, 1: float} */
    public function start(): array
    {
        return $this->line[0];
    }

    /** @return array{0: float, 1: float} */
    public function end(): array
    {
        return $this->line[count($this->line) - 1];
    }

    /** Jarak sepanjang rute ke titik rute terdekat dari (lat, lng). */
    public function nearestDistance(float $lat, float $lng): float
    {
        $best = INF;
        $bestDist = 0.0;
        $n = count($this->line);
        for ($i = 0; $i < $n - 1; ++$i) {
            [$aLat, $aLng] = $this->line[$i];
            [$bLat, $bLng] = $this->line[$i + 1];
            $d = Geo::distanceToSegment($lat, $lng, $aLat, $aLng, $bLat, $bLng);
            if ($d < $best) {
                $best = $d;
                $seg = $this->cum[$i + 1] - $this->cum[$i];
                $toA = Geo::haversine($aLat, $aLng, $lat, $lng);
                $along = $seg > 0 ? min($seg, sqrt(max(0.0, $toA ** 2 - $d ** 2))) : 0.0;
                $bestDist = $this->cum[$i] + $along;
            }
        }

        return $bestDist;
    }

    /** Perubahan arah maksimum (derajat) dari titik $dist sampai $ahead meter ke depan. */
    public function turnAhead(float $dist, float $ahead): float
    {
        if ($this->length <= 0) {
            return 0.0;
        }
        $here = $this->at($dist)['bearing'];
        $max = 0.0;
        for ($d = 10.0; $d <= $ahead; $d += 10.0) {
            if ($dist + $d >= $this->length) {
                break;
            }
            $max = max($max, Geo::angleDiff($here, $this->at($dist + $d)['bearing']));
        }

        return $max;
    }
}
