<?php

declare(strict_types=1);

namespace MotoGuard\Controllers;

use MotoGuard\App;
use MotoGuard\Http\HttpException;
use MotoGuard\Http\Request;
use MotoGuard\Http\Response;
use MotoGuard\Repo\CommandRepo;

/**
 * Matikan/hidupkan mesin dari jarak jauh: buat `commands` (dikirim di balasan ingest berikutnya),
 * status pending → sent → done/failed. Efek ke unit_live diterapkan saat perangkat ack (Engine::applyAck).
 */
final class EngineController
{
    public function __construct(private App $app) {}

    public static function normalizePlate(string $p): string
    {
        return strtoupper((string) preg_replace('/\s+/', '', $p));
    }

    /** POST /api/units/{id}/engine {action: cut|restore, plate} */
    public function command(Request $req): Response
    {
        $db = $this->app->db();
        $st = $db->prepare('SELECT u.id, u.plate, d.id AS device_id, l.engine_cut FROM units u LEFT JOIN devices d ON d.unit_id = u.id LEFT JOIN unit_live l ON l.unit_id = u.id WHERE u.id = ?');
        $st->execute([(int) $req->param('id')]);
        $u = $st->fetch() ?: throw HttpException::notFound('Unit tidak ditemukan');
        if ($u['device_id'] === null) {
            throw HttpException::conflict('Unit tanpa perangkat GPS tidak bisa menerima perintah.');
        }
        $action = $req->str('action');
        if (!in_array($action, ['cut', 'restore'], true)) {
            throw HttpException::validation(['action' => 'Pilih matikan atau hidupkan.']);
        }
        if ($action === 'cut' && self::normalizePlate($req->str('plate')) !== self::normalizePlate((string) $u['plate'])) {
            throw HttpException::validation(['plate' => "Ketik plat {$u['plate']} persis untuk konfirmasi."]);
        }
        $type = $action === 'cut' ? 'engine_cut' : 'engine_restore';
        // Perintah sama yang belum selesai → kembalikan yang ada (tombol ditekan dua kali).
        $p = $db->prepare("SELECT id FROM commands WHERE device_id = ? AND type = ? AND status IN ('pending', 'sent') ORDER BY id DESC LIMIT 1");
        $p->execute([$u['device_id'], $type]);
        $existing = $p->fetchColumn();
        $userId = (int) ($req->attrs['user']['id'] ?? 0) ?: null;
        $id = $existing !== false ? (int) $existing : (new CommandRepo($db))->enqueue((string) $u['device_id'], $type, $userId);

        // Catat di log tindakan alert terbuka terbaru unit ini (konteks insiden).
        $a = $db->prepare('SELECT id FROM alerts WHERE unit_id = ? AND ack_at IS NULL ORDER BY created_at DESC LIMIT 1');
        $a->execute([$u['id']]);
        if (($alertId = $a->fetchColumn()) !== false && $existing === false) {
            $db->prepare('INSERT INTO alert_actions (alert_id, user_id, action, note, created_at) VALUES (?, ?, ?, ?, ?)')
                ->execute([$alertId, $userId, $type, "Perintah #{$id} ke {$u['device_id']}", $this->app->clock()->now()->format('Y-m-d H:i:s.v')]);
        }

        return Response::json(['ok' => true, 'command' => $this->load($id)], $existing !== false ? 200 : 201);
    }

    /** GET /api/commands/{id} */
    public function show(Request $req): Response
    {
        return Response::json(['command' => $this->load((int) $req->param('id'))]);
    }

    /** @return array<string, mixed> */
    private function load(int $id): array
    {
        $st = $this->app->db()->prepare('SELECT id, device_id, type, status, created_at, sent_at, done_at FROM commands WHERE id = ?');
        $st->execute([$id]);
        $c = $st->fetch() ?: throw HttpException::notFound('Perintah tidak ditemukan');
        $c['id'] = (int) $c['id'];

        return $c;
    }
}
