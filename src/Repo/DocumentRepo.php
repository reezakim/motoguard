<?php

declare(strict_types=1);

namespace MotoGuard\Repo;

use MotoGuard\Security\DocumentStorage;
use MotoGuard\Support\Clock;
use PDO;

/** Metadata & akses lampiran identitas privat (KTP, KK, SIM C, selfie, lainnya) di luar webroot. */
final class DocumentRepo
{
    public const TYPES = ['ktp' => 'KTP', 'kk' => 'Kartu Keluarga', 'sim_c' => 'SIM C', 'selfie' => 'Selfie', 'lainnya' => 'Lainnya'];

    public function __construct(
        private PDO $db,
        private Clock $clock,
        private DocumentStorage $storage,
    ) {}

    /** @return array<string, mixed> */
    public function storeForRenter(int $renterId, string $docType, string $cleanBytes, string $mimeType, ?string $label = null): array
    {
        $stored = $this->storage->store($renterId, $docType, $cleanBytes);
        $now = $this->clock->now()->format('Y-m-d H:i:s.v');

        try {
            $this->db->prepare(
                "INSERT INTO renter_documents
                 (renter_id, document_type, label, storage_key, mime_type, file_size_bytes, ciphertext_sha256,
                  file_nonce, file_auth_tag, key_version, status, uploaded_at, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending_review', ?, ?, ?)",
            )->execute([
                $renterId,
                $docType,
                $label,
                $stored['storage_key'],
                $mimeType,
                $stored['file_size_bytes'],
                $stored['ciphertext_sha256'],
                $stored['nonce'],
                $stored['tag'],
                $stored['key_version'],
                $now,
                $now,
                $now,
            ]);
            $id = (int) $this->db->lastInsertId();
        } catch (\Throwable $e) {
            $this->storage->delete($stored['storage_key']);
            throw $e;
        }

        return [
            'id' => $id,
            'renter_id' => $renterId,
            'document_type' => $docType,
            'mime_type' => $mimeType,
            'file_size_bytes' => $stored['file_size_bytes'],
            'status' => 'pending_review',
            'uploaded_at' => $now,
        ];
    }

    /** @return list<array<string, mixed>> */
    public function listMetadataForRenter(int $renterId): array
    {
        $st = $this->db->prepare(
            "SELECT id, renter_id, document_type, label, mime_type, file_size_bytes, status, uploaded_at, reviewed_by, reviewed_at, review_note
             FROM renter_documents WHERE renter_id = ? AND status <> 'deleted' ORDER BY uploaded_at DESC, id DESC",
        );
        $st->execute([$renterId]);

        return array_map(static fn(array $r): array => [
            'id' => (int) $r['id'],
            'renter_id' => (int) $r['renter_id'],
            'document_type' => (string) $r['document_type'],
            'label' => $r['label'],
            'mime_type' => (string) $r['mime_type'],
            'file_size_bytes' => (int) $r['file_size_bytes'],
            'status' => (string) $r['status'],
            'uploaded_at' => (string) $r['uploaded_at'],
            'reviewed_at' => $r['reviewed_at'],
            'review_note' => $r['review_note'],
        ], $st->fetchAll());
    }

    /** @return array<string, mixed>|null */
    public function findRecord(int $docId): ?array
    {
        $st = $this->db->prepare("SELECT * FROM renter_documents WHERE id = ? AND status <> 'deleted'");
        $st->execute([$docId]);
        $row = $st->fetch();

        return is_array($row) ? $row : null;
    }

    /** @return array{bytes: string, mime_type: string, document_type: string, id: int, renter_id: int}|null */
    public function readDecrypted(int $docId): ?array
    {
        $row = $this->findRecord($docId);
        if ($row === null) {
            return null;
        }
        $bytes = $this->storage->read(
            (int) $row['renter_id'],
            (string) $row['document_type'],
            (string) $row['storage_key'],
            (string) $row['ciphertext_sha256'],
            (string) $row['file_nonce'],
            (string) $row['file_auth_tag'],
            (int) $row['key_version'],
        );

        return [
            'id' => (int) $row['id'],
            'renter_id' => (int) $row['renter_id'],
            'document_type' => (string) $row['document_type'],
            'mime_type' => (string) $row['mime_type'],
            'bytes' => $bytes,
        ];
    }

    /** Hapus lunak: baris dan berkas terenkripsi tetap ada, tetapi tidak lagi bisa dibaca lewat aplikasi. */
    /** Hapus semua lampiran penyewa (termasuk yang sudah dihapus lunak) dari disk dan DB. */
    public function purgeRenter(int $renterId): int
    {
        $st = $this->db->prepare('SELECT storage_key FROM renter_documents WHERE renter_id = ?');
        $st->execute([$renterId]);
        $keys = $st->fetchAll(\PDO::FETCH_COLUMN);
        foreach ($keys as $key) {
            $this->storage->delete((string) $key);
        }
        $this->db->prepare('DELETE FROM renter_documents WHERE renter_id = ?')->execute([$renterId]);

        return count($keys);
    }

    public function softDelete(int $docId): void
    {
        $this->db->prepare("UPDATE renter_documents SET status = 'deleted', updated_at = ? WHERE id = ?")
            ->execute([$this->clock->now()->format('Y-m-d H:i:s.v'), $docId]);
    }

    public function review(int $docId, string $status, int $reviewerId, string $note): void
    {
        $now = $this->clock->now()->format('Y-m-d H:i:s.v');
        $this->db->prepare(
            'UPDATE renter_documents SET status = ?, reviewed_by = ?, reviewed_at = ?, review_note = ?, updated_at = ? WHERE id = ?',
        )->execute([$status, $reviewerId, $now, mb_substr($note, 0, 500), $now, $docId]);
    }

    public function countRecentUploads(int $renterId, int $windowSec = 3600): int
    {
        $since = $this->clock->now()->modify("-{$windowSec} seconds")->format('Y-m-d H:i:s.v');
        $st = $this->db->prepare('SELECT COUNT(*) FROM renter_documents WHERE renter_id = ? AND uploaded_at > ?');
        $st->execute([$renterId, $since]);

        return (int) $st->fetchColumn();
    }
}
