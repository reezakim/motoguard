<?php

declare(strict_types=1);

namespace MotoGuard\Repo;

use PDO;

/** Antrian perintah ke perangkat: pending → sent (dikirim di balasan ingest) → done/failed (ack). */
final class CommandRepo
{
    /** Perintah `sent` tanpa ack setelah sekian detik dikirim ulang. */
    public const RESEND_AFTER_SEC = 30;

    public function __construct(private PDO $db) {}

    public function enqueue(string $deviceId, string $type, ?int $userId): int
    {
        $this->db->prepare('INSERT INTO commands (device_id, type, created_by) VALUES (?, ?, ?)')
            ->execute([$deviceId, $type, $userId]);

        return (int) $this->db->lastInsertId();
    }

    /**
     * Ambil perintah yang perlu dikirim lalu tandai `sent`.
     *
     * @return list<array{id: int, type: string}>
     */
    public function takeForDevice(string $deviceId, \DateTimeImmutable $now): array
    {
        $resend = $now->modify('-' . self::RESEND_AFTER_SEC . ' seconds')->format('Y-m-d H:i:s.v');
        $st = $this->db->prepare(
            "SELECT id, type FROM commands
             WHERE device_id = ? AND (status = 'pending' OR (status = 'sent' AND sent_at < ?))
             ORDER BY id",
        );
        $st->execute([$deviceId, $resend]);
        $rows = array_map(
            static fn(array $r): array => ['id' => (int) $r['id'], 'type' => (string) $r['type']],
            $st->fetchAll(),
        );
        if ($rows !== []) {
            $ids = array_column($rows, 'id');
            $in = implode(',', array_fill(0, count($ids), '?'));
            $this->db->prepare("UPDATE commands SET status = 'sent', sent_at = ? WHERE id IN ({$in})")
                ->execute([$now->format('Y-m-d H:i:s.v'), ...$ids]);
        }

        return $rows;
    }

    /**
     * Ack dari perangkat pemilik perintah. Mengembalikan baris perintah atau null bila tidak cocok.
     *
     * @return array{id: int, device_id: string, type: string, status: string, changed: bool}|null
     */
    public function ack(int $id, string $deviceId, bool $ok, \DateTimeImmutable $now): ?array
    {
        $st = $this->db->prepare(
            "UPDATE commands SET status = ?, done_at = ? WHERE id = ? AND device_id = ? AND status IN ('pending', 'sent')",
        );
        $st->execute([$ok ? 'done' : 'failed', $now->format('Y-m-d H:i:s.v'), $id, $deviceId]);
        $changed = $st->rowCount() > 0;
        $get = $this->db->prepare('SELECT id, device_id, type, status FROM commands WHERE id = ? AND device_id = ?');
        $get->execute([$id, $deviceId]);
        $row = $get->fetch();
        if (!is_array($row)) {
            return null;
        }

        return ['id' => (int) $row['id'], 'device_id' => (string) $row['device_id'], 'type' => (string) $row['type'], 'status' => (string) $row['status'], 'changed' => $changed];
    }
}
