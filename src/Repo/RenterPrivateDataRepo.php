<?php

declare(strict_types=1);

namespace MotoGuard\Repo;

use MotoGuard\Domain\Hmac;
use MotoGuard\Security\Crypto;
use MotoGuard\Support\Clock;
use PDO;

/**
 * Payload identitas privat penyewa (nama, lahir, gender, HP, NIK, KK, alamat KTP) terenkripsi AES-256-GCM.
 * Menggunakan blind index `name_hmac` untuk pencarian exact tanpa menyimpan indeks plaintext baru.
 */
final class RenterPrivateDataRepo
{
    public const KEY_ENV = 'DATA_ENCRYPTION_KEY';
    public const CURRENT_KEY_VERSION = 1;

    /** Isian opsional sesuai KTP: kunci => panjang maksimum. */
    public const KTP_FIELDS = [
        'address_ktp' => 200, 'rt_rw' => 10, 'kel_desa' => 80,
        'kecamatan' => 80, 'religion' => 30, 'occupation' => 60,
    ];

    public function __construct(private PDO $db, private Clock $clock, private string $appKey) {}

    public static function aad(int $renterId): string
    {
        return "renter_private:{$renterId}";
    }

    public static function nameHmac(string $fullName, string $appKey): string
    {
        $norm = mb_strtolower(trim((string) preg_replace('/\s+/', ' ', $fullName)));

        return Hmac::of('renter_name', $norm, $appKey);
    }

    /**
     * Payload ditulis utuh: gabungkan dulu dengan find() bila hanya sebagian yang berubah.
     *
     * @param array{full_name: string, birth_date: string, gender: string, phone_number?: ?string, ...<string, ?string>} $payload
     */
    public function upsert(int $renterId, array $payload): void
    {
        $key = Crypto::keyFromEnv(self::KEY_ENV, self::CURRENT_KEY_VERSION);
        $enc = Crypto::encryptJson($payload, $key, self::aad($renterId));
        $nameHmac = self::nameHmac($payload['full_name'], $this->appKey);
        $now = $this->clock->now()->format('Y-m-d H:i:s.v');

        $this->db->prepare(
            'INSERT INTO renter_private_data (renter_id, payload_ciphertext, payload_nonce, payload_tag, key_version, name_hmac, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
               payload_ciphertext = VALUES(payload_ciphertext),
               payload_nonce = VALUES(payload_nonce),
               payload_tag = VALUES(payload_tag),
               key_version = VALUES(key_version),
               name_hmac = VALUES(name_hmac),
               updated_at = VALUES(updated_at)',
        )->execute([
            $renterId,
            $enc['ciphertext'],
            $enc['nonce'],
            $enc['tag'],
            self::CURRENT_KEY_VERSION,
            $nameHmac,
            $now,
        ]);
    }

    /**
     * Penyewa yang NIK-nya belum ada di data terenkripsi (data lama), harus diisi ulang petugas.
     *
     * @return list<int>
     */
    public function renterIdsNeedingNik(): array
    {
        $ids = [];
        foreach ($this->db->query('SELECT id FROM renters WHERE deleted_at IS NULL ORDER BY id')->fetchAll(PDO::FETCH_COLUMN) as $id) {
            if (!isset($this->find((int) $id)['nik'])) {
                $ids[] = (int) $id;
            }
        }

        return $ids;
    }

    /** @return array<string, mixed>|null */
    public function find(int $renterId): ?array
    {
        $st = $this->db->prepare(
            'SELECT payload_ciphertext, payload_nonce, payload_tag, key_version FROM renter_private_data WHERE renter_id = ?',
        );
        $st->execute([$renterId]);
        $row = $st->fetch();
        if (!is_array($row)) {
            return null;
        }
        $key = Crypto::keyFromEnv(self::KEY_ENV, max(1, (int) $row['key_version']));

        return Crypto::decryptJson(
            (string) $row['payload_ciphertext'],
            (string) $row['payload_nonce'],
            (string) $row['payload_tag'],
            $key,
            self::aad($renterId),
        );
    }

    /**
     * Hydrate record renter dari payload terenkripsi bila tersedia (tanpa mengubah kunci array existing).
     *
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    public function hydrateRow(array $row): array
    {
        if (!isset($row['id'])) {
            return $row;
        }
        $priv = $this->find((int) $row['id']);
        // NIK/KK sengaja tidak pernah disalin ke baris: hanya lewat reveal.
        $row['nik_needs_refill'] = !isset($priv['nik']);
        if ($priv === null) {
            return $row;
        }
        if (isset($priv['full_name']) && is_string($priv['full_name'])) {
            $row['name'] = $priv['full_name'];
        }
        if (isset($priv['birth_date']) && is_string($priv['birth_date'])) {
            $row['birth_date'] = $priv['birth_date'];
        }
        if (isset($priv['gender']) && is_string($priv['gender'])) {
            $row['gender'] = $priv['gender'];
        }
        if (array_key_exists('phone_number', $priv)) {
            $row['phone_decrypted'] = $priv['phone_number'];
        }

        return $row;
    }

    /** @return list<int> */
    public function findRenterIdsByExactName(string $fullName): array
    {
        $st = $this->db->prepare('SELECT renter_id FROM renter_private_data WHERE name_hmac = ?');
        $st->execute([self::nameHmac($fullName, $this->appKey)]);

        return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    }
}
