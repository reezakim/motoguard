<?php

declare(strict_types=1);

namespace MotoGuard\Controllers;

use MotoGuard\App;
use MotoGuard\Http\Request;
use MotoGuard\Http\Response;

/**
 * GET /api/live?since=<ms> — sumber peta live.
 * since=0/kosong → semua unit (`full: true`). since>0 → hanya unit yang unit_live-nya berubah.
 * `alerts` = alert terbuka (belum di-ack) 24 jam terakhir, maks 30 — klien membandingkan per id
 * sehingga alert baru muncul dan alert yang di-ack hilang tanpa state tambahan.
 * Jendela tumpang 2 dtk agar update yang commit terlambat tidak terlewat; klien mengganti per id.
 */
final class ApiLiveController
{
    public const OVERLAP_MS = 2000;

    public function __construct(private App $app) {}

    public function live(Request $req): Response
    {
        $now = $this->app->clock()->now();
        $sinceMs = max(0, (int) $req->str('since', '0'));
        $full = $sinceMs === 0;
        $since = self::fromMs(max(0, $sinceMs - self::OVERLAP_MS));

        $sql = "SELECT u.id, u.code, u.plate, u.model, u.status,
                    l.lat, l.lng, l.speed_kmh, l.heading, l.battery, l.ignition, l.recorded_at,
                    l.in_zone, l.out_since, l.live_state, l.engine_cut, l.updated_at,
                    r.id AS rental_id, r.code AS rental_code, r.start_at AS rental_start_at,
                    r.end_at AS rental_end_at, r.daily_rate AS rental_daily_rate, r.zone_minutes AS rental_zone_minutes,
                    p.id AS renter_id, p.name AS renter_name, p.phone_masked AS renter_phone,
                    (SELECT d.id FROM devices d WHERE d.unit_id = u.id AND d.revoked_at IS NULL
                        ORDER BY d.kind = 'phone' DESC LIMIT 1) AS device_id
             FROM units u
             LEFT JOIN unit_live l ON l.unit_id = u.id
             LEFT JOIN rentals r ON r.unit_id = u.id AND r.status = 'aktif'
             LEFT JOIN renters p ON p.id = r.renter_id
             WHERE u.status <> 'nonaktif'" . ($full ? '' : ' AND l.updated_at > :since') . '
             ORDER BY u.code';
        $st = $this->app->db()->prepare($sql);
        $st->execute($full ? [] : ['since' => $since]);
        $units = $st->fetchAll();

        $al = $this->app->db()->prepare(
            'SELECT a.id, a.unit_id, a.rental_id, a.type, a.severity, a.message, a.created_at, a.escalation_level, u.plate
             FROM alerts a JOIN units u ON u.id = a.unit_id
             WHERE a.ack_at IS NULL AND a.created_at > ? ORDER BY a.created_at DESC LIMIT 30',
        );
        $al->execute([$now->modify('-24 hours')->format('Y-m-d H:i:s.v')]);

        return Response::json([
            'now' => (int) $now->format('Uv'),
            'full' => $full,
            'units' => array_map(self::castUnit(...), $units),
            'alerts' => $al->fetchAll(),
        ])->withHeader('Cache-Control', 'no-store');
    }

    private static function fromMs(int $ms): string
    {
        return (new \DateTimeImmutable('@' . intdiv($ms, 1000)))
            ->modify('+' . ($ms % 1000) . ' milliseconds')
            ->format('Y-m-d H:i:s.v');
    }

    /**
     * @param array<string, mixed> $u
     *
     * @return array<string, mixed>
     */
    private static function castUnit(array $u): array
    {
        foreach (['lat', 'lng', 'rental_zone_minutes'] as $k) {
            $u[$k] = $u[$k] === null ? null : (float) $u[$k];
        }
        foreach (['in_zone', 'engine_cut', 'ignition'] as $k) {
            $u[$k] = $u[$k] === null ? null : (bool) $u[$k];
        }

        return $u;
    }
}
