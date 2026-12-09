<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Unit;

use MotoGuard\Domain\Geo;
use MotoGuard\Support\Seeder;
use PHPUnit\Framework\TestCase;

final class GeoTest extends TestCase
{
    private const ALUN = [-6.9218, 107.6070];
    private const SATE = [-6.9025, 107.6187];
    private const PADALARANG = [-6.8430, 107.4760];

    /** @return array<string, mixed> */
    private static function zone(): array
    {
        return ['type' => 'Polygon', 'coordinates' => [[...Seeder::FALLBACK_ZONE, Seeder::FALLBACK_ZONE[0]]]];
    }

    public function testAlunAlunInsideZone(): void
    {
        self::assertTrue(Geo::pointInPolygon(...[...self::ALUN, self::zone()]));
        self::assertSame(0.0, Geo::distanceToPolygon(...[...self::ALUN, self::zone()]));
    }

    public function testPadalarangOutsideZone(): void
    {
        self::assertFalse(Geo::pointInPolygon(...[...self::PADALARANG, self::zone()]));
        $d = Geo::distanceToPolygon(...[...self::PADALARANG, self::zone()]);
        // Tepi barat zona fallback ±107.548 → Padalarang ±8 km di luar
        self::assertGreaterThan(6_000, $d);
        self::assertLessThan(10_000, $d);
    }

    public function testDistanceAlunAlunToGedungSate(): void
    {
        // Koordinat waypoint SIMULATOR.md menghasilkan ±2,50 km garis lurus (lihat DECISIONS).
        $d = Geo::haversine(...[...self::ALUN, ...self::SATE]);
        self::assertEqualsWithDelta(2_505, $d, 25);
        self::assertEqualsWithDelta(2_200, $d, 2_200 * 0.15);
    }

    public function testBearingCardinal(): void
    {
        self::assertEqualsWithDelta(0, Geo::bearing(-6.9, 107.6, -6.8, 107.6), 0.01);
        self::assertEqualsWithDelta(90, Geo::bearing(-6.9, 107.6, -6.9, 107.7), 0.1);
        self::assertEqualsWithDelta(180, Geo::bearing(-6.8, 107.6, -6.9, 107.6), 0.01);
        self::assertEqualsWithDelta(270, Geo::bearing(-6.9, 107.7, -6.9, 107.6), 0.1);
        self::assertEqualsWithDelta(20, Geo::angleDiff(350, 10), 1e-9);
    }

    public function testPolygonHoleAndMulti(): void
    {
        $square = static fn(float $a, float $b): array => [[$a, $a], [$b, $a], [$b, $b], [$a, $b], [$a, $a]];
        $withHole = ['type' => 'Polygon', 'coordinates' => [$square(0, 10), $square(4, 6)]];
        self::assertTrue(Geo::pointInPolygon(2, 2, $withHole));
        self::assertFalse(Geo::pointInPolygon(5, 5, $withHole));
        $multi = ['type' => 'MultiPolygon', 'coordinates' => [[$square(0, 1)], [$square(5, 6)]]];
        self::assertTrue(Geo::pointInPolygon(5.5, 5.5, $multi));
        self::assertFalse(Geo::pointInPolygon(3, 3, $multi));
    }

    public function testDistanceToSegment(): void
    {
        // Titik 0,001° utara dari segmen horizontal → ±111 m
        $d = Geo::distanceToSegment(0.001, 0.5, 0, 0, 0, 1);
        self::assertEqualsWithDelta(111.2, $d, 0.5);
        // Di luar ujung → jarak ke titik ujung
        self::assertEqualsWithDelta(Geo::haversine(0, 2, 0, 1), Geo::distanceToSegment(0, 2, 0, 0, 0, 1), 1);
    }

    public function testInterpolateAlongPolyline(): void
    {
        $line = [[0.0, 0.0], [0.0, 0.01], [0.01, 0.01]];
        $cum = Geo::cumulative($line);
        self::assertEqualsWithDelta(2 * 1_111.95, $cum[2], 1);

        $mid = Geo::along($line, $cum[1] / 2, $cum);
        self::assertEqualsWithDelta(0.005, $mid['lng'], 1e-9);
        self::assertEqualsWithDelta(90, $mid['bearing'], 0.01);
        self::assertSame(0, $mid['segment']);

        $second = Geo::along($line, $cum[1] + 100, $cum);
        self::assertSame(1, $second['segment']);
        self::assertEqualsWithDelta(0, $second['bearing'], 0.01);

        $end = Geo::along($line, 1e9, $cum);
        self::assertSame([0.01, 0.01], [$end['lat'], $end['lng']]);
        self::assertSame(0.0, Geo::along($line, -5)['lat']);
    }

    public function testOffsetRoundTrip(): void
    {
        [$lat, $lng] = Geo::offset(-6.9, 107.6, 500, 45);
        self::assertEqualsWithDelta(500, Geo::haversine(-6.9, 107.6, $lat, $lng), 0.5);
        self::assertEqualsWithDelta(45, Geo::bearing(-6.9, 107.6, $lat, $lng), 0.1);
    }
}
