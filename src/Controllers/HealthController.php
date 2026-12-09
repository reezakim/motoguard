<?php

declare(strict_types=1);

namespace MotoGuard\Controllers;

use MotoGuard\Http\Request;
use MotoGuard\Http\Response;
use PDO;

final class HealthController
{
    /** @param \Closure(): PDO $db */
    public function __construct(private \Closure $db) {}

    public function healthz(Request $req): Response
    {
        $ok = false;
        try {
            $ok = (int) ($this->db)()->query('SELECT 1')->fetchColumn() === 1;
        } catch (\Throwable) {
        }

        return Response::json(['ok' => $ok, 'db' => $ok], $ok ? 200 : 503);
    }
}
