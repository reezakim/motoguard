<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Unit;

use MotoGuard\Domain\Geo;
use PHPUnit\Framework\TestCase;

/** Data geo yang di-commit (hasil bin/fetch-geo.php) lengkap & masuk akal. */
final class GeoDataTest extends TestCase
{
    private const DIR = __DIR__ . '/../../data/geo';

    /** @return array<string, mixed> */
    private static function load(string $file): array
    {
        $d = json_decode((string) file_get_contents($file), true);
        self::assertIsArray($d, $file);

        return $d;
    }

    public function testAllRoutesPresentWithEnoughPoints(): void
    {
        foreach (['kota-loop-1', 'kota-loop-2', 'kota-loop-3', 'keluar-padalarang', 'pulang-padalarang',
            'keluar-lembang', 'pulang-lembang'] as $name) {
            $r = self::load(self::DIR . "/routes/{$name}.geojson");
            self::assertSame('LineString', $r['geometry']['type']);
            $n = count($r['geometry']['coordinates']);
            self::assertTrue($n >= 20 || $r['properties']['source'] === 'fallback', "{$name}: {$n} titik");
        }
    }

    public function testZoneSeparatesCityFromOutside(): void
    {
        $g = self::load(self::DIR . '/zone-bandung.geojson')['features'][0]['geometry'];
        self::assertTrue(Geo::pointInPolygon(-6.8915, 107.6170, $g), 'garasi di dalam');
        self::assertTrue(Geo::pointInPolygon(-6.9218, 107.6070, $g), 'alun-alun di dalam');
        self::assertFalse(Geo::pointInPolygon(-6.8430, 107.4760, $g), 'Padalarang di luar');
        self::assertFalse(Geo::pointInPolygon(-6.8117, 107.6175, $g), 'Lembang di luar');
    }

    public function testLeavingRouteEndsOutsideZone(): void
    {
        $g = self::load(self::DIR . '/zone-bandung.geojson')['features'][0]['geometry'];
        $c = self::load(self::DIR . '/routes/keluar-padalarang.geojson')['geometry']['coordinates'];
        [$lng, $lat] = $c[count($c) - 1];
        self::assertGreaterThan(5_000, Geo::distanceToPolygon($lat, $lng, $g));
    }
}
