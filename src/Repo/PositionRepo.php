<?php

declare(strict_types=1);

namespace MotoGuard\Repo;

use MotoGuard\Domain\Ingest\Packet;
use PDO;

final class PositionRepo
{
    public function __construct(private PDO $db) {}

    public function countReceivedSince(string $deviceId, \DateTimeImmutable $since): int
    {
        $st = $this->db->prepare('SELECT COUNT(*) FROM positions WHERE device_id = ? AND received_at > ?');
        $st->execute([$deviceId, $since->format('Y-m-d H:i:s.v')]);

        return (int) $st->fetchColumn();
    }

    /** @return array{lat: float, lng: float, recorded_at: \DateTimeImmutable, outlier: bool}|null */
    public function last(string $deviceId): ?array
    {
        $st = $this->db->prepare(
            "SELECT lat, lng, recorded_at, JSON_EXTRACT(attrs, '$.outlier') AS outlier
             FROM positions WHERE device_id = ? ORDER BY id DESC LIMIT 1",
        );
        $st->execute([$deviceId]);
        $r = $st->fetch();
        if (!is_array($r)) {
            return null;
        }

        return [
            'lat' => (float) $r['lat'],
            'lng' => (float) $r['lng'],
            'recorded_at' => new \DateTimeImmutable((string) $r['recorded_at'], new \DateTimeZone('UTC')),
            'outlier' => $r['outlier'] === 'true',
        ];
    }

    public function insert(Packet $p, ?int $unitId, \DateTimeImmutable $receivedAt): int
    {
        $this->db->prepare(
            'INSERT INTO positions (device_id, unit_id, recorded_at, received_at, lat, lng, speed_kmh, heading,
             battery, charging, ignition, accuracy_m, attrs) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        )->execute([
            $p->deviceId, $unitId, $p->recordedAt->format('Y-m-d H:i:s.v'), $receivedAt->format('Y-m-d H:i:s.v'),
            $p->lat, $p->lng, $p->speedKmh, $p->heading, $p->battery,
            $p->charging === null ? null : (int) $p->charging,
            $p->ignition === null ? null : (int) $p->ignition,
            $p->accuracyM,
            $p->attrs === [] ? null : json_encode($p->attrs, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        ]);

        return (int) $this->db->lastInsertId();
    }
}
