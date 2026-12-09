<?php

declare(strict_types=1);

// Placeholder sampai S4 (aturan berbasis waktu); tetap hidup agar compose tidak restart-loop, berhenti rapi pada SIGTERM.
use MotoGuard\Support\Log;

require dirname(__DIR__) . '/vendor/autoload.php';

$running = true;
pcntl_async_signals(true);
pcntl_signal(SIGTERM, static function () use (&$running): void {
    $running = false;
});
Log::info('worker: belum diimplementasikan, idle');
while ($running) {
    sleep(5);
}
