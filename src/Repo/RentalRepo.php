<?php

declare(strict_types=1);

namespace MotoGuard\Repo;

use MotoGuard\Domain\Availability;
use PDO;

final class RentalRepo
{
    public function __construct(private PDO $db) {}

    private static function utc(string $s): \DateTimeImmutable
    {
        return new \DateTimeImmutable($s, new \DateTimeZone('UTC'));
    }

    /**
     * Sewa yang memblok (dipesan/aktif) dan mungkin menyentuh [start, end).
     *
     * @return list<array{id: int, code: string, unit_id: int, renter: string, status: string, start_at: \DateTimeImmutable, end_at: \DateTimeImmutable}>
     */
    public function blocking(\DateTimeImmutable $start, \DateTimeImmutable $end, ?int $unitId = null, ?int $exceptRental = null): array
    {
        $sql = "SELECT x.id, x.code, x.unit_id, x.renter_id, COALESCE(r.name, r.code) AS renter, x.status, x.start_at, x.end_at
                FROM rentals x JOIN renters r ON r.id = x.renter_id
                WHERE x.status IN ('dipesan', 'aktif') AND x.start_at < ? AND (x.end_at > ? OR x.status = 'aktif')";
        $args = [$end->format('Y-m-d H:i:s.v'), $start->format('Y-m-d H:i:s.v')];
        if ($unitId !== null) {
            $sql .= ' AND x.unit_id = ?';
            $args[] = $unitId;
        }
        if ($exceptRental !== null) {
            $sql .= ' AND x.id <> ?';
            $args[] = $exceptRental;
        }
        $st = $this->db->prepare($sql . ' ORDER BY x.start_at');
        $st->execute($args);

        return array_map(static fn(array $r): array => [
            'id' => (int) $r['id'], 'code' => (string) $r['code'], 'unit_id' => (int) $r['unit_id'], 'renter' => (string) $r['renter'],
            'status' => (string) $r['status'], 'start_at' => self::utc($r['start_at']), 'end_at' => self::utc($r['end_at']),
        ], $st->fetchAll());
    }

    /**
     * Ketersediaan semua unit aktif untuk [start, end).
     *
     * @return list<array{id: int, code: string, plate: string, model: string, daily_rate: int, status: string, available: bool, reason: ?string, conflicts: list<array{code: string, renter: string, status: string, start_at: string, end_at: string, late: bool}>}>
     */
    public function availability(\DateTimeImmutable $start, \DateTimeImmutable $end, \DateTimeImmutable $now): array
    {
        $byUnit = [];
        foreach ($this->blocking($start, $end) as $r) {
            $byUnit[$r['unit_id']][] = $r;
        }
        $units = $this->db->query("SELECT id, code, plate, model, daily_rate, status FROM units WHERE status <> 'nonaktif' ORDER BY code")->fetchAll();
        $out = [];
        foreach ($units as $u) {
            $c = Availability::conflicts($byUnit[(int) $u['id']] ?? [], $start, $end, $now);
            $reason = $u['status'] === 'perawatan' ? 'perawatan' : ($c !== [] ? 'bentrok' : null);
            $out[] = [
                'id' => (int) $u['id'], 'code' => (string) $u['code'], 'plate' => (string) $u['plate'], 'model' => (string) $u['model'],
                'daily_rate' => (int) $u['daily_rate'], 'status' => (string) $u['status'],
                'available' => $reason === null, 'reason' => $reason,
                'conflicts' => array_map(static fn(array $r): array => [
                    'code' => $r['code'], 'renter' => $r['renter'], 'status' => $r['status'],
                    'start_at' => $r['start_at']->format('Y-m-d\TH:i:s\Z'),
                    'end_at' => $r['end_at']->format('Y-m-d\TH:i:s\Z'),
                    'late' => Availability::isLate($r['status'], $r['end_at'], $now),
                ], $c),
            ];
        }

        return $out;
    }

    public const FILTERS = ['berjalan' => 'Berjalan', 'telat' => 'Telat', 'dipesan' => 'Dipesan', 'selesai' => 'Selesai', 'batal' => 'Batal', 'semua' => 'Semua'];

    private const SELECT = 'SELECT x.*, u.code AS unit_code, u.plate, u.model, r.code AS renter_code, COALESCE(r.name, r.code) AS renter_name,
            r.phone_masked, r.verification, r.blacklisted, z.name AS zone_name,
            CASE WHEN x.status = \'aktif\' AND l.in_zone = 0 THEN l.out_since END AS out_since
        FROM rentals x JOIN units u ON u.id = x.unit_id JOIN renters r ON r.id = x.renter_id LEFT JOIN zones z ON z.id = x.zone_id
        LEFT JOIN unit_live l ON l.unit_id = x.unit_id';

    /** @return list<array<string, mixed>> */
    public function list(string $filter, string $q, \DateTimeImmutable $now, int $limit = 200): array
    {
        return $this->paginate($filter, $q, $now, null, null, 1, $limit)['items'];
    }

    /**
     * Filter & paginasi server-side untuk halaman admin /sewa (termasuk rentang tanggal opsional).
     *
     * @return array{items: list<array<string, mixed>>, total: int, page: int, per_page: int, total_pages: int}
     */
    public function paginate(
        string $filter,
        string $q,
        \DateTimeImmutable $now,
        ?string $fromDate = null,
        ?string $toDate = null,
        int $page = 1,
        int $perPage = 15,
    ): array {
        $page = max(1, $page);
        $perPage = max(1, min(200, $perPage));
        $nowS = $now->format('Y-m-d H:i:s.v');
        [$where, $args] = match ($filter) {
            'berjalan' => ["x.status IN ('aktif', 'dipesan')", []],
            'aktif' => ["x.status = 'aktif'", []],
            'telat' => ["x.status = 'aktif' AND x.end_at < ?", [$nowS]],
            'dipesan', 'selesai', 'batal' => ['x.status = ?', [$filter]],
            default => ['1 = 1', []],
        };
        if ($q !== '') {
            $where .= ' AND (x.code LIKE ? OR r.code LIKE ? OR r.name LIKE ? OR u.plate LIKE ?)';
            array_push($args, "%{$q}%", "%{$q}%", "%{$q}%", "%{$q}%");
        }
        $tz = new \DateTimeZone('Asia/Jakarta');
        $utc = new \DateTimeZone('UTC');
        if ($fromDate !== null && $fromDate !== '') {
            $fd = \DateTimeImmutable::createFromFormat('!Y-m-d', $fromDate, $tz);
            if ($fd !== false) {
                $where .= ' AND x.start_at >= ?';
                $args[] = $fd->setTimezone($utc)->format('Y-m-d H:i:s.v');
            }
        }
        if ($toDate !== null && $toDate !== '') {
            $td = \DateTimeImmutable::createFromFormat('!Y-m-d', $toDate, $tz);
            if ($td !== false) {
                $where .= ' AND x.start_at < ?';
                $args[] = $td->modify('+1 day')->setTimezone($utc)->format('Y-m-d H:i:s.v');
            }
        }
        $cnt = $this->db->prepare(
            "SELECT COUNT(*) FROM rentals x JOIN units u ON u.id = x.unit_id JOIN renters r ON r.id = x.renter_id WHERE {$where}",
        );
        $cnt->execute($args);
        $total = (int) $cnt->fetchColumn();
        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $perPage;

        $order = in_array($filter, ['berjalan', 'aktif', 'telat', 'dipesan'], true) ? 'x.end_at ASC' : 'x.start_at DESC';
        $st = $this->db->prepare(self::SELECT . " WHERE {$where} ORDER BY {$order} LIMIT {$perPage} OFFSET {$offset}");
        $st->execute($args);

        return ['items' => $st->fetchAll(), 'total' => $total, 'page' => $page, 'per_page' => $perPage, 'total_pages' => $totalPages];
    }

    /** @return array<string, int> */
    public function counts(\DateTimeImmutable $now): array
    {
        $st = $this->db->prepare(
            "SELECT SUM(status IN ('aktif','dipesan')) berjalan, SUM(status = 'aktif' AND end_at < ?) telat,
                    SUM(status = 'dipesan') dipesan, SUM(status = 'selesai') selesai, SUM(status = 'batal') batal, COUNT(*) semua FROM rentals",
        );
        $st->execute([$now->format('Y-m-d H:i:s.v')]);

        return array_map('intval', $st->fetch() ?: []);
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        $st = $this->db->prepare(self::SELECT . ' WHERE x.id = ?');
        $st->execute([$id]);
        $r = $st->fetch();

        return $r === false ? null : $r;
    }

    public function nextCode(\DateTimeImmutable $now): string
    {
        $max = (int) $this->db->query("SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(code, '-', -1) AS UNSIGNED)), 0) FROM rentals")->fetchColumn();

        return sprintf('TRX-%s-%04d', $now->format('Y'), $max + 1);
    }

    /**
     * Hapus transaksi yang tidak aktif beserta jejak HP penyewa (perangkat, posisi) dan alertnya.
     * risk_events tidak ikut hilang (FK SET NULL) agar skor risiko penyewa tidak bisa "dicuci".
     *
     * @return array{positions: int, alerts: int}
     */
    public function delete(int $id): array
    {
        $this->db->beginTransaction();
        try {
            $st = $this->db->prepare("SELECT id FROM devices WHERE rental_id = ? AND kind = 'phone'");
            $st->execute([$id]);
            $devices = array_map('strval', $st->fetchAll(PDO::FETCH_COLUMN));
            $positions = 0;
            if ($devices !== []) {
                $in = implode(',', array_fill(0, count($devices), '?'));
                $range = $this->db->prepare("SELECT unit_id, MIN(recorded_at) a, MAX(recorded_at) b FROM positions WHERE device_id IN ({$in}) GROUP BY unit_id");
                $range->execute($devices);
                foreach ($range->fetchAll() as $r) {
                    // Posisi terakhir unit yang berasal dari HP ini ikut dikosongkan.
                    $this->db->prepare('UPDATE unit_live SET lat = NULL, lng = NULL, battery = NULL, recorded_at = NULL WHERE unit_id = ? AND recorded_at BETWEEN ? AND ?')
                        ->execute([$r['unit_id'], $r['a'], $r['b']]);
                }
                $del = $this->db->prepare("DELETE FROM positions WHERE device_id IN ({$in})");
                $del->execute($devices);
                $positions = $del->rowCount();
                $this->db->prepare("DELETE FROM devices WHERE id IN ({$in})")->execute($devices);
            }
            $al = $this->db->prepare('DELETE FROM alerts WHERE rental_id = ?');
            $al->execute([$id]);
            $this->db->prepare('DELETE FROM rentals WHERE id = ?')->execute([$id]);
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }

        return ['positions' => $positions, 'alerts' => $al->rowCount()];
    }
}
