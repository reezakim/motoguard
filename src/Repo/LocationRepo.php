<?php

declare(strict_types=1);

namespace MotoGuard\Repo;

use MotoGuard\Security\Crypto;
use MotoGuard\Support\Clock;
use PDO;

/**
 * Penyimpanan lokasi penyewa (pendaftaran & titik rumah) terenkripsi AES-256-GCM.
 * Tidak menyimpan koordinat atau alamat rumah dalam bentuk plaintext di tabel database.
 */
final class LocationRepo
{
    public const KEY_ENV = 'DATA_ENCRYPTION_KEY';
    public const CURRENT_KEY_VERSION = 1;
    public const MAX_ACCURACY_M = 50000.0;

    public function __construct(private PDO $db, private Clock $clock) {}

    public static function aad(int $renterId, string $locationType): string
    {
        return "renter_location:{$renterId}:{$locationType}";
    }

    /**
     * Validasi koordinat dan kembalikan [lat, lng] float terbatas.
     *
     * @return array{0: float, 1: float}|null
     */
    public static function validateCoords(mixed $latRaw, mixed $lngRaw): ?array
    {
        if (!is_numeric($latRaw) || !is_numeric($lngRaw)) {
            return null;
        }
        $lat = (float) $latRaw;
        $lng = (float) $lngRaw;
        if (!is_finite($lat) || !is_finite($lng)) {
            return null;
        }
        if ($lat < -90.0 || $lat > 90.0 || $lng < -180.0 || $lng > 180.0) {
            return null;
        }

        return [round($lat, 6), round($lng, 6)];
    }

    /**
     * Simpan lokasi baru secara terenkripsi dan tandai sebagai `is_current = 1` dalam satu transaksi.
     *
     * @param array<string, mixed> $payload harus memuat lat, lng, dan opsional address/note
     */
    public function save(
        int $renterId,
        string $locationType,
        string $source,
        array $payload,
        ?float $accuracyM,
        ?\DateTimeImmutable $capturedAt,
        string $verificationStatus = 'unverified',
        ?int $reviewedBy = null,
    ): int {
        $key = Crypto::keyFromEnv(self::KEY_ENV, self::CURRENT_KEY_VERSION);
        $enc = Crypto::encryptJson($payload, $key, self::aad($renterId, $locationType));
        $now = $this->clock->now()->format('Y-m-d H:i:s.v');
        $capStr = $capturedAt?->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s.v');
        $revAt = $reviewedBy !== null ? $now : null;

        $this->db->beginTransaction();
        try {
            $this->db->prepare(
                'UPDATE renter_locations SET is_current = 0, updated_at = ? WHERE renter_id = ? AND location_type = ? AND is_current = 1',
            )->execute([$now, $renterId, $locationType]);

            $this->db->prepare(
                'INSERT INTO renter_locations
                 (renter_id, location_type, source, payload_ciphertext, payload_nonce, payload_tag, key_version,
                  accuracy_m, captured_at, received_at, is_current, verification_status, reviewed_by, reviewed_at, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?, ?, ?, ?)',
            )->execute([
                $renterId,
                $locationType,
                $source,
                $enc['ciphertext'],
                $enc['nonce'],
                $enc['tag'],
                self::CURRENT_KEY_VERSION,
                $accuracyM !== null ? round($accuracyM, 2) : null,
                $capStr,
                $now,
                $verificationStatus,
                $reviewedBy,
                $revAt,
                $now,
                $now,
            ]);
            $id = (int) $this->db->lastInsertId();
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }

        return $id;
    }

    public function hasLocation(int $renterId, string $locationType): bool
    {
        $st = $this->db->prepare(
            'SELECT 1 FROM renter_locations WHERE renter_id = ? AND location_type = ? AND is_current = 1 LIMIT 1',
        );
        $st->execute([$renterId, $locationType]);

        return $st->fetchColumn() !== false;
    }

    /**
     * Ambil lokasi current (registration & home) milik satu penyewa, sudah didekripsi.
     * Hanya boleh dipanggil setelah pemeriksaan kepemilikan / role di controller!
     *
     * @return array{registration: array<string, mixed>|null, home: array<string, mixed>|null}
     */
    public function currentForRenter(int $renterId): array
    {
        $st = $this->db->prepare(
            'SELECT * FROM renter_locations WHERE renter_id = ? AND is_current = 1 ORDER BY id DESC',
        );
        $st->execute([$renterId]);
        $out = ['registration' => null, 'home' => null];
        foreach ($st->fetchAll() as $row) {
            $type = (string) $row['location_type'];
            if (array_key_exists($type, $out) && $out[$type] === null) {
                $out[$type] = $this->decryptRow($row);
            }
        }

        return $out;
    }

    /**
     * Daftar lokasi penyewa untuk Peta Lokasi Penyewa Admin.
     * Hanya dipanggil setelah otorisasi `view_precise_location`.
     *
     * @return list<array<string, mixed>>
     */
    public function listForAdmin(string $status = 'semua', string $type = 'semua', string $q = '', int $limit = 100): array
    {
        $limit = max(1, min(200, $limit));
        $where = ['loc.is_current = 1'];
        $args = [];

        if (in_array($type, ['registration', 'home'], true)) {
            $where[] = 'loc.location_type = ?';
            $args[] = $type;
        }
        if ($status === 'aktif') {
            $where[] = "EXISTS (SELECT 1 FROM rentals x WHERE x.renter_id = r.id AND x.status = 'aktif')";
        } elseif ($status === 'menunggu') {
            $where[] = "r.verification IN ('menunggu_verifikasi', 'perlu_cek_manual', 'perlu_perbaikan', 'belum')";
        }
        if ($q !== '') {
            $where[] = '(r.code LIKE ? OR r.name LIKE ?)';
            $args[] = "%{$q}%";
            $args[] = "%{$q}%";
        }

        $sql = "SELECT loc.*, r.code AS renter_code, r.name AS renter_name, r.verification AS renter_verification,
                       ax.code AS active_rental_code, u.code AS active_unit_code, u.plate AS active_unit_plate, u.model AS active_unit_model
                FROM renter_locations loc
                JOIN renters r ON r.id = loc.renter_id
                LEFT JOIN (
                    SELECT code, unit_id, renter_id,
                           ROW_NUMBER() OVER (PARTITION BY renter_id ORDER BY start_at DESC, id DESC) AS rn
                    FROM rentals WHERE status = 'aktif'
                ) ax ON ax.renter_id = r.id AND ax.rn = 1
                LEFT JOIN units u ON u.id = ax.unit_id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY loc.updated_at DESC
                LIMIT {$limit}";

        $st = $this->db->prepare($sql);
        $st->execute($args);
        $appKey = \MotoGuard\Support\Env::get('APP_KEY');
        $privRepo = is_string($appKey) && $appKey !== '' ? new RenterPrivateDataRepo($this->db, $this->clock, $appKey) : null;
        $points = [];
        foreach ($st->fetchAll() as $row) {
            $dec = $this->decryptRow($row);
            $rName = (string) ($row['renter_name'] ?? '');
            if ($rName === '' && $privRepo !== null) {
                $priv = $privRepo->find((int) $row['renter_id']);
                $rName = is_string($priv['full_name'] ?? null) ? $priv['full_name'] : (string) $row['renter_code'];
            }
            $dec['renter_code'] = (string) $row['renter_code'];
            $dec['renter_name'] = $rName;
            $dec['renter_verification'] = (string) $row['renter_verification'];
            $dec['active_rental'] = $row['active_rental_code'] !== null ? [
                'code' => (string) $row['active_rental_code'],
                'unit_code' => (string) $row['active_unit_code'],
                'plate' => (string) $row['active_unit_plate'],
                'model' => (string) $row['active_unit_model'],
            ] : null;
            $points[] = $dec;
        }

        return $points;
    }

    /** @return array{name: string, address: string, lat: float, lng: float} */
    public function branch(): array
    {
        $row = $this->db->query('SELECT name, address, lat, lng FROM branch_settings WHERE id = 1')->fetch();
        if (!is_array($row)) {
            return [
                'name' => 'Cabang Utama MotoGuard',
                'address' => 'Kota Bandung',
                'lat' => -6.8915,
                'lng' => 107.6170,
            ];
        }

        return [
            'name' => (string) $row['name'],
            'address' => (string) $row['address'],
            'lat' => (float) $row['lat'],
            'lng' => (float) $row['lng'],
        ];
    }

    public function updateBranch(string $name, string $address, float $lat, float $lng, int $actorId): void
    {
        $now = $this->clock->now()->format('Y-m-d H:i:s.v');
        $this->db->prepare(
            'INSERT INTO branch_settings (id, name, address, lat, lng, updated_by, updated_at)
             VALUES (1, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE name = VALUES(name), address = VALUES(address), lat = VALUES(lat),
               lng = VALUES(lng), updated_by = VALUES(updated_by), updated_at = VALUES(updated_at)',
        )->execute([$name, $address, $lat, $lng, $actorId, $now]);
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private function decryptRow(array $row): array
    {
        $renterId = (int) $row['renter_id'];
        $type = (string) $row['location_type'];
        $version = max(1, (int) $row['key_version']);
        $key = Crypto::keyFromEnv(self::KEY_ENV, $version);
        $payload = Crypto::decryptJson(
            (string) $row['payload_ciphertext'],
            (string) $row['payload_nonce'],
            (string) $row['payload_tag'],
            $key,
            self::aad($renterId, $type),
        );

        return [
            'id' => (int) $row['id'],
            'renter_id' => $renterId,
            'location_type' => $type,
            'source' => (string) $row['source'],
            'lat' => isset($payload['lat']) ? (float) $payload['lat'] : null,
            'lng' => isset($payload['lng']) ? (float) $payload['lng'] : null,
            'address' => $payload['address'] ?? null,
            'note' => $payload['note'] ?? null,
            'accuracy_m' => $row['accuracy_m'] !== null ? (float) $row['accuracy_m'] : null,
            'captured_at' => $row['captured_at'],
            'received_at' => (string) $row['received_at'],
            'verification_status' => (string) $row['verification_status'],
            'reviewed_by' => $row['reviewed_by'] !== null ? (int) $row['reviewed_by'] : null,
            'reviewed_at' => $row['reviewed_at'],
        ];
    }
}
