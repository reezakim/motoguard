<?php

declare(strict_types=1);

namespace MotoGuard\Repo;

use PDO;

final class AlertRepo
{
    public function __construct(private PDO $db) {}

    /**
     * Alert `info` (kembali ke zona, sinyal kembali) langsung tercatat ditangani sistem: muncul di riwayat, bukan daftar terbuka.
     *
     * @param array<string, mixed> $data
     */
    public function create(int $unitId, ?int $rentalId, string $type, string $severity, string $message, array $data, \DateTimeImmutable $at): int
    {
        $ts = $at->format('Y-m-d H:i:s.v');
        $this->db->prepare('INSERT INTO alerts (unit_id, rental_id, type, severity, message, data, created_at, ack_at, escalation_level) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)')
            ->execute([$unitId, $rentalId, $type, $severity, mb_substr($message, 0, 500), json_encode($data, JSON_THROW_ON_ERROR), $ts, $severity === 'info' ? $ts : null]);

        return (int) $this->db->lastInsertId();
    }

    public function lastAt(int $unitId, string $type): ?\DateTimeImmutable
    {
        $st = $this->db->prepare('SELECT MAX(created_at) FROM alerts WHERE unit_id = ? AND type = ?');
        $st->execute([$unitId, $type]);
        $v = $st->fetchColumn();

        return is_string($v) ? new \DateTimeImmutable($v, new \DateTimeZone('UTC')) : null;
    }

    /** Ada alert terbuka tipe ini untuk transaksi? (cegah duplikat per kejadian) */
    public function openExists(int $unitId, string $type, ?int $rentalId): bool
    {
        $st = $this->db->prepare('SELECT 1 FROM alerts WHERE unit_id = ? AND type = ? AND ack_at IS NULL AND rental_id <=> ? LIMIT 1');
        $st->execute([$unitId, $type, $rentalId]);

        return $st->fetchColumn() !== false;
    }

    public function existsForRental(int $rentalId, string $type): bool
    {
        $st = $this->db->prepare('SELECT 1 FROM alerts WHERE rental_id = ? AND type = ? LIMIT 1');
        $st->execute([$rentalId, $type]);

        return $st->fetchColumn() !== false;
    }

    public function lastAtForRental(int $rentalId, string $type): ?\DateTimeImmutable
    {
        $st = $this->db->prepare('SELECT MAX(created_at) FROM alerts WHERE rental_id = ? AND type = ?');
        $st->execute([$rentalId, $type]);
        $v = $st->fetchColumn();

        return is_string($v) ? new \DateTimeImmutable($v, new \DateTimeZone('UTC')) : null;
    }
}
