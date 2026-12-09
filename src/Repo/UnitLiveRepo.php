<?php

declare(strict_types=1);

namespace MotoGuard\Repo;

use MotoGuard\Domain\Ingest\Packet;
use PDO;

final class UnitLiveRepo
{
    public function __construct(private PDO $db) {}

    /** @return array<string, mixed>|null */
    public function find(int $unitId): ?array
    {
        $st = $this->db->prepare('SELECT * FROM unit_live WHERE unit_id = ?');
        $st->execute([$unitId]);
        $row = $st->fetch();

        return is_array($row) ? $row : null;
    }

    /** @param array{in_zone: bool, out_since: ?string, overspeed_count: int, live_state: string} $rules */
    public function applyPacket(int $unitId, Packet $p, array $rules, \DateTimeImmutable $now): void
    {
        $this->db->prepare(
            'INSERT INTO unit_live (unit_id, lat, lng, speed_kmh, heading, battery, ignition, recorded_at, in_zone, out_since, overspeed_count, live_state, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?) AS n
             ON DUPLICATE KEY UPDATE lat = n.lat, lng = n.lng, speed_kmh = n.speed_kmh, heading = n.heading,
               battery = COALESCE(n.battery, unit_live.battery), ignition = COALESCE(n.ignition, unit_live.ignition),
               recorded_at = n.recorded_at, in_zone = n.in_zone, out_since = n.out_since, overspeed_count = n.overspeed_count,
               live_state = n.live_state, updated_at = n.updated_at',
        )->execute([
            $unitId, $p->lat, $p->lng, $p->speedKmh, $p->heading, $p->battery,
            $p->ignition === null ? null : (int) $p->ignition,
            $p->recordedAt->format('Y-m-d H:i:s.v'), (int) $rules['in_zone'], $rules['out_since'], $rules['overspeed_count'],
            $rules['live_state'], $now->format('Y-m-d H:i:s.v'),
        ]);
    }
}
