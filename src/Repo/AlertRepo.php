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

    /**
     * Satu alert "sinyal hilang" per sewa. Kejadian berikutnya membuka lagi alert yang sama
     * (hitungan naik, waktu & eskalasi diulang) alih-alih menambah baris seperti log.
     *
     * @param array<string, mixed> $data
     */
    public function signalLost(int $unitId, int $rentalId, string $message, array $data, \DateTimeImmutable $at): int
    {
        $st = $this->db->prepare("SELECT id, data FROM alerts WHERE rental_id = ? AND type = 'signal_lost' ORDER BY id DESC LIMIT 1");
        $st->execute([$rentalId]);
        $row = $st->fetch();
        if (!is_array($row)) {
            return $this->create($unitId, $rentalId, 'signal_lost', 'bahaya', $message, $data + ['count' => 1], $at);
        }
        $old = is_string($row['data']) ? json_decode($row['data'], true) : null;
        $count = (is_array($old) ? (int) ($old['count'] ?? 1) : 1) + 1;
        $ts = $at->format('Y-m-d H:i:s.v');
        $this->db->prepare(
            "UPDATE alerts SET message = ?, data = ?, severity = 'bahaya', escalation_level = 1, created_at = ?, ack_at = NULL, ack_by = NULL
             WHERE id = ?",
        )->execute([
            mb_substr($message . " Sudah {$count}× selama sewa ini.", 0, 500),
            json_encode($data + ['count' => $count], JSON_THROW_ON_ERROR),
            $ts,
            $row['id'],
        ]);
        $this->action((int) $row['id'], 'dibuka_lagi', "Sinyal hilang lagi ({$count}×).", $ts);

        return (int) $row['id'];
    }

    /** Sinyal kembali: alert sinyal hilang sewa ini ditutup sistem dengan catatan, tanpa alert baru. */
    public function signalBack(int $rentalId, string $note, \DateTimeImmutable $at): bool
    {
        $ts = $at->format('Y-m-d H:i:s.v');
        $st = $this->db->prepare("SELECT id FROM alerts WHERE rental_id = ? AND type = 'signal_lost' AND ack_at IS NULL");
        $st->execute([$rentalId]);
        $ids = $st->fetchAll(PDO::FETCH_COLUMN);
        foreach ($ids as $id) {
            $this->db->prepare('UPDATE alerts SET ack_at = ?, ack_by = NULL WHERE id = ?')->execute([$ts, $id]);
            $this->action((int) $id, 'sinyal_kembali', $note, $ts);
        }

        return $ids !== [];
    }

    private function action(int $alertId, string $action, string $note, string $ts): void
    {
        $this->db->prepare('INSERT INTO alert_actions (alert_id, user_id, action, note, created_at) VALUES (?, NULL, ?, ?, ?)')
            ->execute([$alertId, $action, mb_substr($note, 0, 500), $ts]);
    }
}
