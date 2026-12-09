<?php

declare(strict_types=1);

// Front controller sementara (diganti kernel HTTP di S0-03).
use MotoGuard\Support\Db;

require dirname(__DIR__) . '/vendor/autoload.php';

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if ($path === '/healthz') {
    $db = false;
    try {
        $db = Db::shared()->query('SELECT 1')->fetchColumn() == 1;
    } catch (\Throwable) {
    }
    header('Content-Type: application/json');
    http_response_code($db ? 200 : 503);
    echo json_encode(['ok' => $db, 'db' => $db]);
    exit;
}
http_response_code(404);
echo 'Not Found';
