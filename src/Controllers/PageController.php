<?php

declare(strict_types=1);

namespace MotoGuard\Controllers;

use MotoGuard\App;
use MotoGuard\Http\HttpException;
use MotoGuard\Http\Page;
use MotoGuard\Http\Request;
use MotoGuard\Http\Response;
use MotoGuard\Support\Env;

final class PageController
{
    public function __construct(private App $app) {}

    /**
     * Data awal peta (zona + konfigurasi) untuk semua halaman berpeta.
     *
     * @return array{zones: list<array<string, mixed>>, config: array<string, mixed>}
     */
    public static function mapBoot(App $app): array
    {
        $zones = array_map(static fn(array $z): array => [
            'id' => (int) $z['id'],
            'name' => (string) $z['name'],
            'kind' => (string) $z['kind'],
            'geometry' => json_decode((string) $z['polygon'], true),
        ], $app->db()->query('SELECT id, name, kind, polygon FROM zones ORDER BY is_default DESC, id')->fetchAll());

        return [
            'zones' => $zones,
            'config' => [
                'pollMs' => 2000,
                'hiddenPollMs' => 10000,
                'feePerHour' => Env::int('ZONE_FEE_PER_HOUR', 20000),
                'overspeedKmh' => Env::int('OVERSPEED_KMH', 70),
                'signalLostSec' => Env::int('SIGNAL_LOST_SEC', 60),
                'demo' => Page::demoMode(),
                'garage' => [-6.8915, 107.6170],
                'tileUrl' => \MotoGuard\Http\Kernel::tileUrl(),
            ],
        ];
    }

    public function home(Request $req): Response
    {
        return (new Page($this->app))->render($req, 'pages/home', 'Peta Live', 'peta', [
            'bodyClass' => 'is-map',
            'styles' => ['/assets/vendor/leaflet/leaflet.css', '/assets/css/map.css'],
            'classicScripts' => ['/assets/vendor/leaflet/leaflet.js'],
            'scripts' => ['/assets/js/live.js'],
            'boot' => self::mapBoot($this->app),
        ]);
    }

    /** /_ui — etalase komponen, hanya dev. */
    public function ui(Request $req): Response
    {
        if (App::isProd()) {
            throw HttpException::notFound();
        }

        return (new Page($this->app))->render($req, 'pages/ui', 'Komponen UI', '');
    }
}
