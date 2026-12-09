<?php

declare(strict_types=1);

// php bin/fetch-geo.php [--only=zona|rute]
// Unduh batas Kota Bandung (Nominatim) + rute simulator (OSRM demo) ke data/geo/. Di-commit; tidak dipakai saat runtime.
// Jika jaringan gagal: zona = poligon fallback, rute = garis lurus antar waypoint (ditandai source=fallback).
use MotoGuard\Domain\Geo;
use MotoGuard\Support\Seeder;

require dirname(__DIR__) . '/vendor/autoload.php';

const UA = 'MotoGuard/0.1 (demo monitoring rental motor; data dibundel sekali)';
const WP = [
    'GRS' => [-6.8915, 107.6170], 'ALN' => [-6.9218, 107.6070], 'GDS' => [-6.9025, 107.6187],
    'DGO' => [-6.8850, 107.6135], 'STB' => [-6.9147, 107.6022], 'PST' => [-6.8935, 107.5850],
    'TSM' => [-6.9254, 107.6366], 'BBT' => [-6.9480, 107.6330], 'UIN' => [-6.9310, 107.7170],
    'CMH' => [-6.8722, 107.5425], 'PDL' => [-6.8430, 107.4760], 'LBG' => [-6.8117, 107.6175],
];
const ROUTES = [
    'kota-loop-1' => ['GRS', 'GDS', 'ALN', 'STB', 'PST', 'DGO', 'GRS'],
    'kota-loop-2' => ['GRS', 'TSM', 'BBT', 'UIN', 'TSM', 'GRS'],
    'kota-loop-3' => ['GRS', 'DGO', 'ALN', 'BBT', 'GDS', 'GRS'],
    'keluar-padalarang' => ['PST', 'CMH', 'PDL'],
    'pulang-padalarang' => ['PDL', 'CMH', 'PST'],
    'keluar-lembang' => ['DGO', 'LBG'],
    'pulang-lembang' => ['LBG', 'DGO'],
];

$dir = dirname(__DIR__) . '/data/geo';
$only = getopt('', ['only::'])['only'] ?? null;

/** @return array<mixed>|null */
function getJson(string $url): ?array
{
    $ctx = stream_context_create(['http' => [
        'header' => 'User-Agent: ' . UA . "\r\nAccept: application/json\r\n",
        'timeout' => 20,
        'ignore_errors' => true,
    ]]);
    $body = @file_get_contents($url, false, $ctx);
    $status = isset($http_response_header[0]) ? (int) (explode(' ', $http_response_header[0])[1] ?? 0) : 0;
    if ($body === false || $status !== 200) {
        fwrite(STDERR, "  gagal {$status}: {$url}\n");

        return null;
    }
    $data = json_decode($body, true);

    return is_array($data) ? $data : null;
}

/** @param array<string, mixed> $data */
function save(string $file, array $data): void
{
    file_put_contents($file, json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
}

$report = [];

if ($only === null || $only === 'zona') {
    $q = http_build_query([
        'q' => 'Kota Bandung, Jawa Barat, Indonesia', 'format' => 'geojson', 'polygon_geojson' => 1,
        'polygon_threshold' => 0.0005, 'limit' => 5,
    ]);
    $res = getJson('https://nominatim.openstreetmap.org/search?' . $q);
    $geom = null;
    foreach ($res['features'] ?? [] as $f) {
        $g = $f['geometry'] ?? [];
        if (in_array($g['type'] ?? '', ['Polygon', 'MultiPolygon'], true)
            && Geo::pointInPolygon(WP['ALN'][0], WP['ALN'][1], $g)) {
            $geom = $g;
            break;
        }
    }
    $source = 'nominatim';
    if ($geom === null) {
        $geom = ['type' => 'Polygon', 'coordinates' => [[...Seeder::FALLBACK_ZONE, Seeder::FALLBACK_ZONE[0]]]];
        $source = 'fallback';
    }
    save("{$dir}/zone-bandung.geojson", ['type' => 'FeatureCollection', 'features' => [[
        'type' => 'Feature',
        'properties' => ['name' => 'Kota Bandung', 'source' => $source, 'attribution' => '© OpenStreetMap contributors'],
        'geometry' => $geom,
    ]]]);
    $check = [];
    foreach (WP as $code => [$lat, $lng]) {
        $check[] = $code . (Geo::pointInPolygon($lat, $lng, $geom) ? ':dalam' : ':LUAR');
    }
    $report[] = "zona: {$source}; " . implode(' ', $check);
    sleep(1);
}

if ($only === null || $only === 'rute') {
    foreach (ROUTES as $name => $codes) {
        $pts = array_map(static fn(string $c): string => WP[$c][1] . ',' . WP[$c][0], $codes);
        $res = getJson('https://router.project-osrm.org/route/v1/driving/' . implode(';', $pts)
            . '?overview=full&geometries=geojson');
        $coords = $res['routes'][0]['geometry']['coordinates'] ?? null;
        $source = 'osrm';
        if (!is_array($coords) || count($coords) < 20) {
            $coords = array_map(static fn(string $c): array => [WP[$c][1], WP[$c][0]], $codes);
            $source = 'fallback';
        }
        $coords = array_map(static fn(array $c): array => [round((float) $c[0], 6), round((float) $c[1], 6)], $coords);
        $line = array_map(static fn(array $c): array => [$c[1], $c[0]], $coords);
        $cum = Geo::cumulative($line);
        $len = $cum[count($cum) - 1];
        save("{$dir}/routes/{$name}.geojson", [
            'type' => 'Feature',
            'properties' => [
                'name' => $name, 'waypoints' => $codes, 'source' => $source,
                'distance_m' => (int) round($len), 'points' => count($coords),
                'attribution' => '© OpenStreetMap contributors, rute: OSRM',
            ],
            'geometry' => ['type' => 'LineString', 'coordinates' => $coords],
        ]);
        $report[] = sprintf('%-18s %-8s %5d titik %6.1f km', $name, $source, count($coords), $len / 1000);
        sleep(1);
    }
}

echo implode("\n", $report), "\n";
