<?php

declare(strict_types=1);

// php bin/seed.php --allow-demo-seed — hanya untuk seeding manual di dev lokal (dilarang di produksi & tidak berjalan otomatis).
use MotoGuard\App;
use MotoGuard\Support\Db;
use MotoGuard\Support\Env;
use MotoGuard\Support\Log;
use MotoGuard\Support\Seeder;
use MotoGuard\Support\SystemClock;

require dirname(__DIR__) . '/vendor/autoload.php';

$o = getopt('', ['db::', 'allow-demo-seed']);
if (App::isProd()) {
    fwrite(STDERR, "DITOLAK: bin/seed.php tidak diizinkan pada APP_ENV=prod.\n");
    exit(2);
}
if (!isset($o['allow-demo-seed'])) {
    fwrite(STDERR, "Seeding demo otomatis dinonaktifkan. Tambahkan --allow-demo-seed jika benar-benar ingin mengisi data sintetis dev.\n");
    exit(2);
}

$db = Db::connect(isset($o['db']) && is_string($o['db']) ? $o['db'] : null);
$counts = (new Seeder($db, Env::require('APP_KEY'), new SystemClock()))->run(Env::require('DEMO_PASSWORD'));
Log::info('seed', ['new' => $counts]);
