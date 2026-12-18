<?php

declare(strict_types=1);

namespace MotoGuard\Repo;

use PDO;

final class DeviceRepo
{
    public function __construct(private PDO $db) {}

    private const BASE32 = 'abcdefghijklmnopqrstuvwxyz234567';

    /** @return array{id: string, unit_id: int|null, kind: string, revoked: bool, rental_status: string|null, created_at: string}|null */
    public function find(string $id): ?array
    {
        $st = $this->db->prepare(
            'SELECT d.id, d.unit_id, d.kind, d.revoked_at, d.created_at, r.status AS rental_status
             FROM devices d LEFT JOIN rentals r ON r.id = d.rental_id WHERE d.id = ?',
        );
        $st->execute([$id]);
        $row = $st->fetch();
        if (!is_array($row)) {
            return null;
        }

        return [
            'id' => (string) $row['id'], 'unit_id' => $row['unit_id'] === null ? null : (int) $row['unit_id'],
            'kind' => (string) $row['kind'], 'revoked' => $row['revoked_at'] !== null,
            'rental_status' => $row['rental_status'] === null ? null : (string) $row['rental_status'],
            'created_at' => (string) $row['created_at'],
        ];
    }

    /** HP penyewa untuk satu sewa. ID acak (100 bit) karena ID itulah satu-satunya kredensial ingest. */
    public function createPhone(int $unitId, int $rentalId, \DateTimeImmutable $now): string
    {
        $id = 'mg-';
        for ($i = 0; $i < 20; ++$i) {
            $id .= self::BASE32[random_int(0, 31)];
        }
        $this->db->prepare("INSERT INTO devices (id, unit_id, rental_id, kind, label, created_at) VALUES (?, ?, ?, 'phone', 'HP penyewa', ?)")
            ->execute([$id, $unitId, $rentalId, $now->format('Y-m-d H:i:s.v')]);
        // Posisi lama unit (penyewa sebelumnya) tidak boleh terbawa ke sewa ini.
        $this->db->prepare('DELETE FROM unit_live WHERE unit_id = ?')->execute([$unitId]);

        return $id;
    }

    /** @return array{id: string, revoked_at: string|null, last_seen_at: string|null}|null */
    public function phoneForRental(int $rentalId): ?array
    {
        $st = $this->db->prepare("SELECT id, revoked_at, last_seen_at FROM devices WHERE rental_id = ? AND kind = 'phone' ORDER BY created_at DESC LIMIT 1");
        $st->execute([$rentalId]);
        $row = $st->fetch();

        return is_array($row) ? $row : null;
    }

    /** Sewa berakhir: HP ditolak mulai sekarang, lepas dari unit, dan posisinya tidak menempel di unit. */
    public function revokeForRental(int $rentalId, \DateTimeImmutable $now): void
    {
        $st = $this->db->prepare("SELECT unit_id FROM devices WHERE rental_id = ? AND kind = 'phone' AND revoked_at IS NULL");
        $st->execute([$rentalId]);
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $unitId) {
            $this->db->prepare('DELETE FROM unit_live WHERE unit_id = ?')->execute([$unitId]);
        }
        $this->db->prepare("UPDATE devices SET revoked_at = ?, unit_id = NULL WHERE rental_id = ? AND kind = 'phone' AND revoked_at IS NULL")
            ->execute([$now->format('Y-m-d H:i:s.v'), $rentalId]);
    }

    public function touch(string $id, \DateTimeImmutable $at): void
    {
        $this->db->prepare('UPDATE devices SET last_seen_at = ? WHERE id = ?')->execute([$at->format('Y-m-d H:i:s.v'), $id]);
    }
}
