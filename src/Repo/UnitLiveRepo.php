<?php

declare(strict_types=1);

namespace MotoGuard\Repo;

use MotoGuard\Domain\Ingest\Packet;
use PDO;

final class UnitLiveRepo
{
    /** Status yang boleh ditimpa langsung oleh paket posisi (sisanya dikelola mesin aturan S4). */
    public const MOTION_STATES = ['parkir', 'bergerak', 'sinyal_hilang'];
    public const MOVING_MIN_KMH = 3;

    public function __construct(private PDO $db) {}

    /** @return array<string, mixed>|null */
    public function find(int $unitId): ?array
    {
        $st = $this->db->prepare('SELECT * FROM unit_live WHERE unit_id = ?');
        $st->execute([$unitId]);
        $row = $st->fetch();

        return is_array($row) ? $row : null;
    }

    public function applyPacket(int $unitId, Packet $p, ?string $currentState, \DateTimeImmutable $now): void
    {
        // Berhenti dengan mesin hidup (lampu merah) tetap "bergerak"; parkir = mesin mati / diam tanpa info mesin.
        $motion = $p->speedKmh >= self::MOVING_MIN_KMH || $p->ignition === true ? 'bergerak' : 'parkir';
        $state = $currentState === null || in_array($currentState, self::MOTION_STATES, true) ? $motion : $currentState;
        $this->db->prepare(
            'INSERT INTO unit_live (unit_id, lat, lng, speed_kmh, heading, battery, ignition, recorded_at, live_state, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?) AS n
             ON DUPLICATE KEY UPDATE lat = n.lat, lng = n.lng, speed_kmh = n.speed_kmh, heading = n.heading,
               battery = COALESCE(n.battery, unit_live.battery), ignition = COALESCE(n.ignition, unit_live.ignition),
               recorded_at = n.recorded_at, live_state = n.live_state, updated_at = n.updated_at',
        )->execute([
            $unitId, $p->lat, $p->lng, $p->speedKmh, $p->heading, $p->battery,
            $p->ignition === null ? null : (int) $p->ignition,
            $p->recordedAt->format('Y-m-d H:i:s.v'), $state, $now->format('Y-m-d H:i:s.v'),
        ]);
    }
}
