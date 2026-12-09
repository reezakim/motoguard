<?php

declare(strict_types=1);

namespace MotoGuard\Sim;

final class RouteLoader
{
    /** @return array<string, Route> nama → rute dari data/geo/routes/*.geojson */
    public static function load(string $dir): array
    {
        $routes = [];
        foreach (glob(rtrim($dir, '/') . '/*.geojson') ?: [] as $file) {
            $geo = json_decode((string) file_get_contents($file), true);
            $coords = $geo['geometry']['coordinates'] ?? [];
            if (!is_array($coords) || count($coords) < 2) {
                continue;
            }
            $name = basename($file, '.geojson');
            $routes[$name] = new Route($name, array_map(
                static fn(array $c): array => [(float) $c[1], (float) $c[0]],
                $coords,
            ));
        }
        ksort($routes);

        return $routes;
    }
}
