<?php

declare(strict_types=1);

namespace MotoGuard\Controllers;

use MotoGuard\App;
use MotoGuard\Http\Request;
use MotoGuard\Http\Response;

/** GET /api/live?since=<ms>. Versi dasar S0: semua unit + alert baru; filter "hanya yang berubah" di S1-06. */
final class ApiLiveController
{
    public function __construct(private App $app) {}

    public function live(Request $req): Response
    {
        $now = $this->app->clock()->now();
        $sinceMs = max(0, (int) $req->str('since', '0'));
        $since = (new \DateTimeImmutable('@' . intdiv($sinceMs, 1000)))
            ->modify('+' . ($sinceMs % 1000) . ' milliseconds');

        $units = $this->app->db()->query(
            "SELECT u.id, u.code, u.plate, u.model, u.status,
                    l.lat, l.lng, l.speed_kmh, l.heading, l.battery, l.ignition, l.recorded_at,
                    l.in_zone, l.out_since, l.live_state, l.engine_cut,
                    r.id AS rental_id, r.code AS rental_code, r.end_at AS rental_end_at,
                    p.id AS renter_id, p.name AS renter_name
             FROM units u
             LEFT JOIN unit_live l ON l.unit_id = u.id
             LEFT JOIN rentals r ON r.unit_id = u.id AND r.status = 'aktif'
             LEFT JOIN renters p ON p.id = r.renter_id
             WHERE u.status <> 'nonaktif'
             ORDER BY u.code",
        )->fetchAll();

        $st = $this->app->db()->prepare(
            'SELECT a.id, a.unit_id, a.rental_id, a.type, a.severity, a.message, a.created_at, a.ack_at, u.plate
             FROM alerts a JOIN units u ON u.id = a.unit_id
             WHERE a.created_at > ? ORDER BY a.created_at DESC LIMIT 50',
        );
        $st->execute([$since->format('Y-m-d H:i:s.v')]);

        return Response::json([
            'now' => (int) $now->format('Uv'),
            'units' => array_map(self::castUnit(...), $units),
            'alerts' => $st->fetchAll(),
        ]);
    }

    /**
     * @param array<string, mixed> $u
     *
     * @return array<string, mixed>
     */
    private static function castUnit(array $u): array
    {
        foreach (['lat', 'lng'] as $k) {
            $u[$k] = $u[$k] === null ? null : (float) $u[$k];
        }
        foreach (['in_zone', 'engine_cut', 'ignition'] as $k) {
            $u[$k] = $u[$k] === null ? null : (bool) $u[$k];
        }

        return $u;
    }
}
