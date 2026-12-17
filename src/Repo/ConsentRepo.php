<?php

declare(strict_types=1);

namespace MotoGuard\Repo;

use MotoGuard\Support\Clock;
use PDO;

/** Pencatatan persetujuan (consent) terpisah per tujuan dan versi pemberitahuan privasi. */
final class ConsentRepo
{
    public const POLICY_VERSION = '2026-12-v1';

    public const PURPOSE_TEXTS = [
        'registration_location' => 'MotoGuard meminta satu titik lokasi perangkat saat pendaftaran untuk membantu admin mengenali lokasi pengajuan. Lokasi tidak dipantau terus-menerus.',
        'home_location' => 'Titik dan alamat rumah/domisili yang Anda nyatakan hanya dipakai untuk administrasi penyewaan dan hanya dilihat oleh petugas berwenang.',
        'identity_documents' => 'Foto KTP, SIM C, dan selfie disimpan terenkripsi secara privat hanya untuk verifikasi manual identitas penyewa.',
        'phone_tracking' => 'Penyewa setuju lokasi, kecepatan, dan baterai HP-nya dikirim ke MotoGuard lewat aplikasi Traccar Client selama masa sewa. Pelacakan berhenti saat motor dikembalikan; riwayat posisi dihapus 30 hari setelah sewa selesai. Yang terlacak adalah HP, bukan motor.',
    ];

    public function __construct(private PDO $db, private Clock $clock) {}

    public function record(int $renterId, string $consentType, ?string $policyVersion = null, ?int $rentalId = null, ?int $recordedBy = null): int
    {
        if (!isset(self::PURPOSE_TEXTS[$consentType])) {
            throw new \InvalidArgumentException('Jenis consent tidak dikenal: ' . $consentType);
        }
        $version = $policyVersion ?? self::POLICY_VERSION;
        $hash = hash('sha256', self::PURPOSE_TEXTS[$consentType]);
        $now = $this->clock->now()->format('Y-m-d H:i:s.v');

        $this->db->prepare(
            'INSERT INTO consent_records (renter_id, rental_id, consent_type, policy_version, purpose_text_hash, accepted_at, recorded_by, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
        )->execute([$renterId, $rentalId, $consentType, $version, $hash, $now, $recordedBy, $now]);

        return (int) $this->db->lastInsertId();
    }

    public function hasActiveConsent(int $renterId, string $consentType): bool
    {
        $st = $this->db->prepare(
            'SELECT 1 FROM consent_records WHERE renter_id = ? AND consent_type = ? AND withdrawn_at IS NULL LIMIT 1',
        );
        $st->execute([$renterId, $consentType]);

        return $st->fetchColumn() !== false;
    }

    /** @return list<array<string, mixed>> */
    public function forRenter(int $renterId): array
    {
        $st = $this->db->prepare(
            'SELECT id, consent_type, policy_version, purpose_text_hash, accepted_at, withdrawn_at
             FROM consent_records WHERE renter_id = ? ORDER BY accepted_at DESC',
        );
        $st->execute([$renterId]);

        return $st->fetchAll();
    }
}
