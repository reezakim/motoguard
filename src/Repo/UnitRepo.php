<?php

declare(strict_types=1);

namespace MotoGuard\Repo;

use PDO;

final class UnitRepo
{
    public function __construct(private PDO $db) {}

    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        return $this->db->query(
            'SELECT u.*, d.id AS device_id, d.kind AS device_kind, d.last_seen_at, l.live_state,
                    (SELECT COUNT(*) FROM rentals r WHERE r.unit_id = u.id) AS rental_count
             FROM units u LEFT JOIN devices d ON d.unit_id = u.id LEFT JOIN unit_live l ON l.unit_id = u.id
             ORDER BY u.code',
        )->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        $st = $this->db->prepare('SELECT u.*, d.id AS device_id FROM units u LEFT JOIN devices d ON d.unit_id = u.id WHERE u.id = ?');
        $st->execute([$id]);
        $r = $st->fetch();

        return is_array($r) ? $r : null;
    }

    public function codeTaken(string $code, ?int $exceptId = null): bool
    {
        $st = $this->db->prepare('SELECT id FROM units WHERE code = ? AND id <> ?');
        $st->execute([$code, $exceptId ?? 0]);

        return $st->fetchColumn() !== false;
    }

    public function plateTaken(string $plate, ?int $exceptId = null): bool
    {
        $st = $this->db->prepare('SELECT id FROM units WHERE plate = ? AND id <> ?');
        $st->execute([$plate, $exceptId ?? 0]);

        return $st->fetchColumn() !== false;
    }

    /** @return array{id: string, unit_id: int|null}|null */
    public function device(string $id): ?array
    {
        $st = $this->db->prepare('SELECT id, unit_id FROM devices WHERE id = ?');
        $st->execute([$id]);
        $r = $st->fetch();

        return is_array($r) ? ['id' => (string) $r['id'], 'unit_id' => $r['unit_id'] === null ? null : (int) $r['unit_id']] : null;
    }

    /** Pasang device ke unit (buat bila belum ada); string kosong = lepas. */
    public function pairDevice(int $unitId, string $deviceId, string $kind): void
    {
        $this->db->prepare('UPDATE devices SET unit_id = NULL WHERE unit_id = ? AND id <> ?')->execute([$unitId, $deviceId]);
        if ($deviceId === '') {
            return;
        }
        $this->db->prepare(
            'INSERT INTO devices (id, unit_id, kind, label) VALUES (?, ?, ?, ?) AS n
             ON DUPLICATE KEY UPDATE unit_id = n.unit_id',
        )->execute([$deviceId, $unitId, $kind, 'Perangkat ' . $deviceId]);
    }
}
