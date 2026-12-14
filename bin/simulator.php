<?php

declare(strict_types=1);

// Simulator motor palsu: kirim posisi OsmAnd ke INGEST_URL. Berhenti rapi pada SIGTERM/SIGINT.
use MotoGuard\Sim\HttpTransport;
use MotoGuard\Sim\RouteLoader;
use MotoGuard\Sim\Simulator;
use MotoGuard\Support\Db;
use MotoGuard\Support\Env;
use MotoGuard\Support\Log;
use MotoGuard\Support\SystemClock;
use Random\Engine\Mt19937;
use Random\Randomizer;

require dirname(__DIR__) . '/vendor/autoload.php';

$running = true;
if (function_exists('pcntl_async_signals')) {
    pcntl_async_signals(true);
    $stop = static function () use (&$running): void {
        $running = false;
    };
    pcntl_signal(SIGTERM, $stop);
    pcntl_signal(SIGINT, $stop);
}

$routes = RouteLoader::load(dirname(__DIR__) . '/data/geo/routes');
$http = new HttpTransport();
$sim = new Simulator(
    Db::waitFor(60),
    $routes,
    $http,
    new SystemClock(),
    new Randomizer(new Mt19937()),
    Env::get('INGEST_URL', 'http://app/ingest/osmand') ?? 'http://app/ingest/osmand',
    max(1.0, (float) Env::int('SIM_INTERVAL_SEC', 2)),
    Env::int('SIM_UNITS', 8),
    max(1.0, (float) (Env::get('SIM_TIME_SCALE', '1') ?? '1')),
);
Log::info('simulator_start', ['routes' => array_keys($routes), 'ingest' => Env::get('INGEST_URL')]);

$tick = 1.0;
$last = microtime(true);
$nextSummary = $last + 60;
while ($running) {
    $now = microtime(true);
    try {
        $sim->step(min(5.0, $now - $last));
    } catch (PDOException $e) {
        Log::error('simulator_db', ['message' => $e->getMessage()]);
        sleep(3);
        if (MotoGuard\Http\Kernel::isDbDown($e)) {
            try {
                $sim->useDb(Db::connect());
                Log::info('simulator_db_reconnected');
            } catch (PDOException) {
                // DB belum siap; coba lagi di putaran berikutnya.
            }
        }
    }
    $last = $now;
    if ($now >= $nextSummary) {
        $sum = $sim->summary();
        Log::info('simulator', $sum + ($sum['failed'] > 0 ? ['last_error' => $http->lastError] : []));
        $nextSummary = $now + 60;
    }
    $sleep = $tick - (microtime(true) - $now);
    if ($sleep > 0) {
        usleep((int) ($sleep * 1_000_000));
    }
}
Log::info('simulator_stop');
