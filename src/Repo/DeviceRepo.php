<?php

declare(strict_types=1);

namespace MotoGuard\Repo;

use PDO;

final class DeviceRepo
{
    public function __construct(private PDO $db) {}

    /** @return array{id: string, unit_id: int|null, kind: string}|null */
    public function find(string $id): ?array
    {
        $st = $this->db->prepare('SELECT id, unit_id, kind FROM devices WHERE id = ?');
        $st->execute([$id]);
        $row = $st->fetch();
        if (!is_array($row)) {
            return null;
        }

        return ['id' => (string) $row['id'], 'unit_id' => $row['unit_id'] === null ? null : (int) $row['unit_id'], 'kind' => (string) $row['kind']];
    }

    public function touch(string $id, \DateTimeImmutable $at): void
    {
        $this->db->prepare('UPDATE devices SET last_seen_at = ? WHERE id = ?')->execute([$at->format('Y-m-d H:i:s.v'), $id]);
    }
}
