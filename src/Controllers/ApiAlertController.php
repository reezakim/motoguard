<?php

declare(strict_types=1);

namespace MotoGuard\Controllers;

use MotoGuard\App;
use MotoGuard\Http\HttpException;
use MotoGuard\Http\Request;
use MotoGuard\Http\Response;

final class ApiAlertController
{
    public function __construct(private App $app) {}

    /** POST /api/alerts/{id}/ack */
    public function ack(Request $req): Response
    {
        $id = (int) $req->param('id');
        $user = (int) ($req->attrs['user']['id'] ?? 0);
        $st = $this->app->db()->prepare('UPDATE alerts SET ack_at = ?, ack_by = ? WHERE id = ? AND ack_at IS NULL');
        $st->execute([$this->app->clock()->now()->format('Y-m-d H:i:s.v'), $user, $id]);
        $exists = $this->app->db()->prepare('SELECT ack_at FROM alerts WHERE id = ?');
        $exists->execute([$id]);
        if ($exists->fetchColumn() === false) {
            throw HttpException::notFound('Alert tidak ditemukan');
        }

        return Response::json(['ok' => true, 'id' => $id]);
    }
}
