<?php

declare(strict_types=1);

namespace MotoGuard\Repo;

use PDO;

final class RenterRepo
{
    public function __construct(private PDO $db) {}

    /**
     * @param string $filter semua|cek|blacklist|ditolak
     *
     * @return list<array<string, mixed>>
     */
    public function all(string $filter = 'semua', string $q = ''): array
    {
        $where = ['1 = 1'];
        $args = [];
        $where[] = match ($filter) {
            'cek' => "r.verification = 'perlu_cek_manual'",
            'blacklist' => 'r.blacklisted = 1',
            'ditolak' => "r.verification = 'ditolak'",
            default => '1 = 1',
        };
        if ($q !== '') {
            $where[] = '(r.name LIKE ? OR r.code LIKE ?)';
            $args[] = '%' . $q . '%';
            $args[] = '%' . $q . '%';
        }
        $st = $this->db->prepare(
            'SELECT r.id, r.code, r.name, r.nik_masked, r.phone_masked, r.gender, r.birth_date, r.sim_valid_until,
                    r.verification, r.verification_note, r.risk_score, r.blacklisted, r.created_at,
                    (SELECT COUNT(*) FROM rentals x WHERE x.renter_id = r.id AND x.status <> \'batal\') AS rentals,
                    (SELECT COUNT(*) FROM rentals x WHERE x.renter_id = r.id AND x.status = \'aktif\') AS active
             FROM renters r WHERE ' . implode(' AND ', $where) . ' ORDER BY r.code',
        );
        $st->execute($args);

        return $st->fetchAll();
    }

    /** @return array<string, int> */
    public function counts(): array
    {
        $row = $this->db->query(
            "SELECT COUNT(*) semua, SUM(verification = 'perlu_cek_manual') cek, SUM(blacklisted = 1) blacklist,
                    SUM(verification = 'ditolak') ditolak FROM renters",
        )->fetch();

        return array_map('intval', $row ?: []);
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        $st = $this->db->prepare('SELECT * FROM renters WHERE id = ?');
        $st->execute([$id]);
        $r = $st->fetch();

        return $r === false ? null : $r;
    }

    /**
     * Penyewa lain dengan NIK atau no HP sama (R2/R3).
     *
     * @return list<array{code: string, name: string, blacklisted: bool, same_nik: bool, same_phone: bool}>
     */
    public function matches(string $nikHmac, string $phoneHmac, ?int $exceptId = null): array
    {
        $st = $this->db->prepare(
            'SELECT code, name, blacklisted, nik_hmac = ? AS same_nik, phone_hmac = ? AS same_phone
             FROM renters WHERE (nik_hmac = ? OR phone_hmac = ?) AND id <> ? ORDER BY code',
        );
        $st->execute([$nikHmac, $phoneHmac, $nikHmac, $phoneHmac, $exceptId ?? 0]);

        return array_map(static fn(array $r): array => [
            'code' => (string) $r['code'], 'name' => (string) $r['name'], 'blacklisted' => (bool) $r['blacklisted'],
            'same_nik' => (bool) $r['same_nik'], 'same_phone' => (bool) $r['same_phone'],
        ], $st->fetchAll());
    }

    public function nextCode(): string
    {
        $max = (int) $this->db->query("SELECT COALESCE(MAX(CAST(SUBSTRING(code, 5) AS UNSIGNED)), 0) FROM renters WHERE code LIKE 'PNY-%'")->fetchColumn();

        return sprintf('PNY-%03d', $max + 1);
    }

    /** @return list<array<string, mixed>> */
    public function rentals(int $renterId, int $limit = 10): array
    {
        $st = $this->db->prepare(
            'SELECT x.id, x.code, x.start_at, x.end_at, x.returned_at, x.status, x.total, u.plate
             FROM rentals x JOIN units u ON u.id = x.unit_id WHERE x.renter_id = ? ORDER BY x.start_at DESC LIMIT ' . $limit,
        );
        $st->execute([$renterId]);

        return $st->fetchAll();
    }

    /** @return list<array<string, mixed>> */
    public function riskEvents(int $renterId): array
    {
        $st = $this->db->prepare(
            'SELECT e.kind, e.points, e.created_at, x.code AS rental_code FROM risk_events e
             LEFT JOIN rentals x ON x.id = e.rental_id WHERE e.renter_id = ? ORDER BY e.created_at DESC LIMIT 20',
        );
        $st->execute([$renterId]);

        return $st->fetchAll();
    }
}
