<?php

declare(strict_types=1);

// php bin/migrate.php [--wait-db=60] [--db=nama_db]
use MotoGuard\Support\Db;
use MotoGuard\Support\Log;
use MotoGuard\Support\Migrator;

require dirname(__DIR__) . '/vendor/autoload.php';

$opts = getopt('', ['wait-db::', 'db::']);
$wait = isset($opts['wait-db']) ? (int) $opts['wait-db'] : 0;
$db = isset($opts['db']) && is_string($opts['db']) ? $opts['db'] : null;

$pdo = Db::waitFor($wait, $db);
$applied = (new Migrator($pdo, dirname(__DIR__) . '/migrations'))->run();
Log::info('migrate', ['applied' => $applied, 'db' => $db ?? 'default']);
