<?php

declare(strict_types=1);

namespace MotoGuard\Repo;

use PDO;

final class RenterRepo
{
    public function __construct(
        private PDO $db,
        private ?RenterPrivateDataRepo $privateData = null,
    ) {}

    /**
     * @param string $filter semua|menunggu|cek|blacklist|ditolak
     *
     * @return list<array<string, mixed>>
     */
    public function all(string $filter = 'semua', string $q = ''): array
    {
        $where = ['1 = 1'];
        $args = [];
        $where[] = match ($filter) {
            'menunggu' => "r.verification IN ('menunggu_verifikasi', 'perlu_perbaikan', 'belum')",
            'menunggu_verifikasi' => "r.verification IN ('menunggu_verifikasi', 'belum')",
            'perlu_perbaikan' => "r.verification = 'perlu_perbaikan'",
            'cek', 'perlu_cek_manual' => "r.verification = 'perlu_cek_manual'",
            'lolos' => "r.verification = 'lolos' AND r.blacklisted = 0",
            'blacklist' => 'r.blacklisted = 1',
            'ditolak' => "r.verification = 'ditolak'",
            default => '1 = 1',
        };
        if ($q !== '') {
            if ($this->privateData !== null) {
                $matchedIds = $this->privateData->findRenterIdsByExactName($q);
                $clauses = ['r.code LIKE ?', 'r.name LIKE ?'];
                $args[] = '%' . $q . '%';
                $args[] = '%' . $q . '%';
                if ($matchedIds !== []) {
                    $placeholders = implode(',', array_fill(0, count($matchedIds), '?'));
                    $clauses[] = "r.id IN ({$placeholders})";
                    array_push($args, ...$matchedIds);
                }
                $where[] = '(' . implode(' OR ', $clauses) . ')';
            } else {
                $where[] = '(r.name LIKE ? OR r.code LIKE ?)';
                $args[] = '%' . $q . '%';
                $args[] = '%' . $q . '%';
            }
        }
        $st = $this->db->prepare(
            'SELECT r.id, r.code, r.name, r.nik_masked, r.phone_masked, r.gender, r.birth_date, r.sim_valid_until,
                    r.verification, r.verification_note, r.customer_note, r.reviewed_by, r.reviewed_at,
                    r.risk_score, r.blacklisted, r.created_at,
                    (SELECT COUNT(*) FROM rentals x WHERE x.renter_id = r.id AND x.status <> \'batal\') AS rentals,
                    (SELECT COUNT(*) FROM rentals x WHERE x.renter_id = r.id AND x.status = \'aktif\') AS active
             FROM renters r WHERE ' . implode(' AND ', $where) . ' ORDER BY r.created_at DESC, r.id DESC',
        );
        $st->execute($args);
        $rows = $st->fetchAll();

        return $this->privateData !== null
            ? array_map(fn(array $r): array => $this->privateData->hydrateRow($r), $rows)
            : $rows;
    }

    /**
     * Filter & paginasi server-side untuk halaman admin /penyewa.
     *
     * @return array{items: list<array<string, mixed>>, total: int, page: int, per_page: int, total_pages: int}
     */
    public function paginate(string $status = 'semua', string $q = '', int $page = 1, int $perPage = 15): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $all = $this->all($status, $q);
        // Jika pencarian parsial nama dienkripsi pada renter_private_data, cocokkan juga secara in-memory pada hasil terdekripsi.
        if ($q !== '' && $all === [] && $this->privateData !== null) {
            $needle = mb_strtolower($q);
            $all = array_values(array_filter(
                $this->all($status, ''),
                static fn(array $r): bool => str_contains(mb_strtolower((string) ($r['name'] ?? '')), $needle)
                    || str_contains(mb_strtolower((string) ($r['code'] ?? '')), $needle),
            ));
        }
        $total = count($all);
        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $totalPages);
        $items = array_slice($all, ($page - 1) * $perPage, $perPage);

        return ['items' => $items, 'total' => $total, 'page' => $page, 'per_page' => $perPage, 'total_pages' => $totalPages];
    }

    /** @return array<string, int> */
    public function counts(): array
    {
        $row = $this->db->query(
            "SELECT COUNT(*) semua,
                    SUM(verification IN ('menunggu_verifikasi', 'perlu_perbaikan', 'belum')) menunggu,
                    SUM(verification = 'perlu_cek_manual') cek,
                    SUM(blacklisted = 1) blacklist,
                    SUM(verification = 'ditolak') ditolak
             FROM renters",
        )->fetch();

        return array_map('intval', $row ?: []);
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        $st = $this->db->prepare('SELECT * FROM renters WHERE id = ?');
        $st->execute([$id]);
        $r = $st->fetch();
        if ($r === false) {
            return null;
        }

        return $this->privateData !== null ? $this->privateData->hydrateRow($r) : $r;
    }

    /**
     * Penyewa lain dengan NIK atau no HP sama (R2/R3).
     *
     * @return list<array{id: int, code: string, name: string, blacklisted: bool, same_nik: bool, same_phone: bool}>
     */
    public function matches(string $nikHmac, string $phoneHmac, ?int $exceptId = null): array
    {
        $st = $this->db->prepare(
            'SELECT id, code, name, blacklisted, nik_hmac = ? AS same_nik, phone_hmac = ? AS same_phone
             FROM renters WHERE (nik_hmac = ? OR phone_hmac = ?) AND id <> ? ORDER BY code',
        );
        $st->execute([$nikHmac, $phoneHmac, $nikHmac, $phoneHmac, $exceptId ?? 0]);

        return array_map(function (array $r): array {
            $name = (string) ($r['name'] ?? '');
            if ($name === '' && $this->privateData !== null) {
                $priv = $this->privateData->find((int) $r['id']);
                $name = is_string($priv['full_name'] ?? null) ? $priv['full_name'] : (string) $r['code'];
            }

            return [
                'id' => (int) $r['id'],
                'code' => (string) $r['code'],
                'name' => $name !== '' ? $name : (string) $r['code'],
                'blacklisted' => (bool) $r['blacklisted'],
                'same_nik' => (bool) $r['same_nik'],
                'same_phone' => (bool) $r['same_phone'],
            ];
        }, $st->fetchAll());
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
