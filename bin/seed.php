<?php

declare(strict_types=1);

// php bin/seed.php — data demo sintetis, aman dijalankan berulang.
use MotoGuard\Support\Db;
use MotoGuard\Support\Env;
use MotoGuard\Support\Log;
use MotoGuard\Support\Seeder;
use MotoGuard\Support\SystemClock;

require dirname(__DIR__) . '/vendor/autoload.php';

$o = getopt('', ['db::']);
$db = Db::connect(isset($o['db']) && is_string($o['db']) ? $o['db'] : null);
$counts = (new Seeder($db, Env::require('APP_KEY'), new SystemClock()))->run(Env::require('DEMO_PASSWORD'));
Log::info('seed', ['new' => $counts]);
