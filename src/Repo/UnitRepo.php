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
             FROM units u LEFT JOIN devices d ON d.unit_id = u.id AND d.kind = \'tracker\' LEFT JOIN unit_live l ON l.unit_id = u.id
             ORDER BY u.code',
        )->fetchAll();
    }

    /**
     * Filter & paginasi server-side untuk halaman admin /armada.
     *
     * @return array{items: list<array<string, mixed>>, total: int, page: int, per_page: int, total_pages: int}
     */
    public function paginate(string $status = 'semua', string $q = '', int $page = 1, int $perPage = 15): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $where = ['1 = 1'];
        $args = [];
        if (in_array($status, ['tersedia', 'disewa', 'perawatan', 'nonaktif'], true)) {
            $where[] = 'u.status = ?';
            $args[] = $status;
        }
        if ($q !== '') {
            $where[] = '(u.code LIKE ? OR u.plate LIKE ? OR u.model LIKE ?)';
            array_push($args, "%{$q}%", "%{$q}%", "%{$q}%");
        }
        $whereSql = implode(' AND ', $where);
        $cnt = $this->db->prepare("SELECT COUNT(*) FROM units u WHERE {$whereSql}");
        $cnt->execute($args);
        $total = (int) $cnt->fetchColumn();
        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $perPage;

        $st = $this->db->prepare(
            "SELECT u.*, d.id AS device_id, d.kind AS device_kind, d.last_seen_at, l.live_state,
                    (SELECT COUNT(*) FROM rentals r WHERE r.unit_id = u.id) AS rental_count
             FROM units u LEFT JOIN devices d ON d.unit_id = u.id AND d.kind = 'tracker' LEFT JOIN unit_live l ON l.unit_id = u.id
             WHERE {$whereSql}
             ORDER BY u.code
             LIMIT {$perPage} OFFSET {$offset}",
        );
        $st->execute($args);

        return ['items' => $st->fetchAll(), 'total' => $total, 'page' => $page, 'per_page' => $perPage, 'total_pages' => $totalPages];
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        $st = $this->db->prepare('SELECT u.*, d.id AS device_id FROM units u LEFT JOIN devices d ON d.unit_id = u.id AND d.kind = \'tracker\' WHERE u.id = ?');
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
        $this->db->prepare("UPDATE devices SET unit_id = NULL WHERE unit_id = ? AND id <> ? AND kind = 'tracker'")->execute([$unitId, $deviceId]);
        if ($deviceId === '') {
            return;
        }
        $this->db->prepare(
            'INSERT INTO devices (id, unit_id, kind, label) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE unit_id = VALUES(unit_id)',
        )->execute([$deviceId, $unitId, $kind, 'Perangkat ' . $deviceId]);
    }
}
