<?php

declare(strict_types=1);

namespace MotoGuard\Controllers;

use MotoGuard\App;
use MotoGuard\Http\Request;
use MotoGuard\Http\Response;

final class HealthController
{
    public function __construct(private App $app) {}

    public function healthz(Request $req): Response
    {
        $ok = false;
        try {
            $ok = (int) $this->app->db()->query('SELECT 1')->fetchColumn() === 1;
        } catch (\Throwable) {
        }

        return Response::json(['ok' => $ok, 'db' => $ok], $ok ? 200 : 503);
    }
}
