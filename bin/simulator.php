<?php

declare(strict_types=1);

// Placeholder sampai sprint yang mengimplementasikannya; tetap hidup agar compose tidak restart-loop.
use MotoGuard\Support\Log;

require dirname(__DIR__) . '/vendor/autoload.php';

Log::info('simulator: belum diimplementasikan, idle');
for (;;) {
    sleep(3600);
}
