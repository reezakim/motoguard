<?php

declare(strict_types=1);

namespace MotoGuard\Repo;

use MotoGuard\Support\Clock;
use PDO;

/**
 * Audit log append-only untuk aksi sensitif.
 * DILARANG menyimpan NIK, nomor HP utuh, alamat lengkap, koordinat, isi file, token, atau kata sandi di `reason`.
 */
final class AuditRepo
{
    public function __construct(private PDO $db, private Clock $clock) {}

    public function record(
        ?int $actorUserId,
        string $action,
        string $entityType,
        string|int|null $entityId,
        string $result = 'success',
        ?string $reason = null,
        ?string $requestId = null,
    ): void {
        if (!in_array($result, ['success', 'denied', 'failure'], true)) {
            $result = 'failure';
        }
        $cleanReason = $reason !== null && $reason !== '' ? mb_substr(self::sanitizeReason($reason), 0, 500) : null;
        $this->db->prepare(
            'INSERT INTO audit_logs (actor_user_id, action, entity_type, entity_id, result, reason, request_id, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
        )->execute([
            $actorUserId,
            mb_substr($action, 0, 80),
            mb_substr($entityType, 0, 50),
            $entityId !== null ? mb_substr((string) $entityId, 0, 64) : null,
            $result,
            $cleanReason,
            $requestId !== null ? mb_substr($requestId, 0, 64) : null,
            $this->clock->now()->format('Y-m-d H:i:s.v'),
        ]);
    }

    /** @return list<array<string, mixed>> */
    public function recent(int $limit = 100): array
    {
        $limit = max(1, min(500, $limit));
        $st = $this->db->query(
            "SELECT a.*, u.email AS actor_email, u.role AS actor_role
             FROM audit_logs a LEFT JOIN users u ON u.id = a.actor_user_id
             ORDER BY a.id DESC LIMIT {$limit}",
        );

        return $st ? $st->fetchAll() : [];
    }

    /** Redaksi otomatis pola NIK 16 digit atau koordinat mentah agar tidak bocor ke audit log. */
    private static function sanitizeReason(string $reason): string
    {
        $s = (string) preg_replace('/\b\d{16}\b/', '[REDACTED_ID]', $reason);
        $s = (string) preg_replace('/-?\d{1,3}\.\d{4,}\s*,\s*-?\d{1,3}\.\d{4,}/', '[REDACTED_COORD]', $s);

        return $s;
    }
}
