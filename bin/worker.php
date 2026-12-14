<?php

declare(strict_types=1);

// Worker aturan berbasis waktu: php bin/worker.php [--once]
use MotoGuard\Support\Db;
use MotoGuard\Support\Env;
use MotoGuard\Support\Log;
use MotoGuard\Support\SystemClock;
use MotoGuard\Worker\Worker;

require dirname(__DIR__) . '/vendor/autoload.php';

$once = in_array('--once', $_SERVER['argv'] ?? [], true);
$interval = max(1, Env::int('WORKER_INTERVAL_SEC', 5));
$running = true;
pcntl_async_signals(true);
pcntl_signal(SIGTERM, static function () use (&$running): void {
    $running = false;
});
pcntl_signal(SIGINT, static function () use (&$running): void {
    $running = false;
});

$legacyTelemetry = !MotoGuard\App::isProd() && Env::bool('LEGACY_GPS_DEMO');
$worker = null;
$totals = [];
$lastLog = time();
Log::info('worker: mulai', ['interval_sec' => $interval, 'escalate_sec' => Env::int('ESCALATE_SEC', 600), 'legacy_telemetry' => $legacyTelemetry]);
while ($running) {
    try {
        $worker ??= new Worker(Db::connect(), new SystemClock(), Env::int('SIGNAL_LOST_SEC', 60), Env::int('ESCALATE_SEC', 600), $legacyTelemetry);
        foreach ($worker->tick() as $k => $v) {
            $totals[$k] = ($totals[$k] ?? 0) + $v;
        }
    } catch (Throwable $e) {
        Log::error('worker: tick gagal', ['ex' => $e::class, 'message' => $e->getMessage()]);
        $worker = null; // sambung ulang DB di tick berikutnya
    }
    if ($once) {
        break;
    }
    if (time() - $lastLog >= 60) {
        Log::info('worker: ringkasan 1 mnt', $totals);
        $totals = [];
        $lastLog = time();
    }
    // usleep terputus oleh sinyal (pcntl async) → SIGTERM tetap ditanggapi cepat.
    usleep($interval * 1_000_000);
}
Log::info('worker: berhenti');
