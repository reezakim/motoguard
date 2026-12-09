<?php

declare(strict_types=1);

namespace MotoGuard\Rental;

use MotoGuard\Domain\Fees;
use MotoGuard\Http\HttpException;
use MotoGuard\Rules\RiskScore;
use PDO;

/** Pengembalian unit: hitung biaya akhir (S3-06), tulis risk_events & skor (R6). */
final class Returns
{
    public function __construct(private PDO $db) {}

    private static function utc(string $s): \DateTimeImmutable
    {
        return new \DateTimeImmutable($s, new \DateTimeZone('UTC'));
    }

    /**
     * R4: menit di luar zona dari pasangan alert geofence_exit → geofence_return.
     * Keluar tanpa kembali dihitung sampai `$until`.
     *
     * @param list<array{type: string, at: \DateTimeImmutable}> $events urut waktu
     */
    public static function outsideMinutes(array $events, \DateTimeImmutable $until): float
    {
        $sec = 0;
        $out = null;
        foreach ($events as $e) {
            if ($e['at'] > $until) {
                break;
            }
            if ($e['type'] === 'geofence_exit' && $out === null) {
                $out = $e['at'];
            } elseif ($e['type'] === 'geofence_return' && $out !== null) {
                $sec += $e['at']->getTimestamp() - $out->getTimestamp();
                $out = null;
            }
        }
        if ($out !== null) {
            $sec += max(0, $until->getTimestamp() - $out->getTimestamp());
        }

        return $sec / 60;
    }

    /** @return list<array{type: string, at: \DateTimeImmutable}> */
    private function zoneEvents(int $rentalId): array
    {
        $st = $this->db->prepare("SELECT type, created_at FROM alerts WHERE rental_id = ? AND type IN ('geofence_exit', 'geofence_return') ORDER BY created_at, id");
        $st->execute([$rentalId]);

        return array_map(static fn(array $r): array => ['type' => (string) $r['type'], 'at' => self::utc($r['created_at'])], $st->fetchAll());
    }

    /** @return array<string, int> */
    private function alertCounts(int $rentalId): array
    {
        $st = $this->db->prepare('SELECT type, COUNT(*) FROM alerts WHERE rental_id = ? GROUP BY type');
        $st->execute([$rentalId]);

        return array_map('intval', $st->fetchAll(PDO::FETCH_KEY_PAIR));
    }

    /**
     * @param array<string, mixed> $rental baris rentals
     *
     * @return array{base: int, zone: int, zone_minutes: float, late: int, late_hours: int, total: int, risk: list<array{kind: string, points: int}>, score_before: int, score_after: int, suggest_blacklist: bool}
     */
    public function preview(array $rental, \DateTimeImmutable $at, string $payment = 'lunas'): array
    {
        $id = (int) $rental['id'];
        $minutes = self::outsideMinutes($this->zoneEvents($id), $at);
        $zone = Fees::zone($minutes);
        $lateH = Fees::lateHours(self::utc($rental['end_at']), $at);
        $late = Fees::late(self::utc($rental['end_at']), $at, (int) $rental['daily_rate']);
        $base = (int) $rental['base_fee'];
        $risk = RiskScore::eventsForReturn($lateH, $minutes, $this->alertCounts($id), $payment);
        $st = $this->db->prepare('SELECT COALESCE(SUM(points), 0) FROM risk_events WHERE renter_id = ?');
        $st->execute([$rental['renter_id']]);
        $before = (int) $st->fetchColumn();
        $after = $before + array_sum(array_column($risk, 'points'));

        return [
            'base' => $base, 'zone' => $zone, 'zone_minutes' => round($minutes, 1), 'late' => $late, 'late_hours' => $lateH,
            'total' => $base + $zone + $late, 'risk' => $risk, 'score_before' => $before, 'score_after' => $after,
            'suggest_blacklist' => RiskScore::suggestBlacklist($after),
        ];
    }

    /**
     * @param array<string, mixed> $rental
     *
     * @return array{base: int, zone: int, zone_minutes: float, late: int, late_hours: int, total: int, risk: list<array{kind: string, points: int}>, score_before: int, score_after: int, suggest_blacklist: bool}
     */
    public function complete(array $rental, \DateTimeImmutable $at, string $payment): array
    {
        if ($rental['status'] !== 'aktif') {
            throw HttpException::conflict('Hanya sewa aktif yang bisa dikembalikan.');
        }
        $p = $this->preview($rental, $at, $payment);
        $ts = $at->format('Y-m-d H:i:s.v');
        $this->db->beginTransaction();
        try {
            $this->db->prepare(
                "UPDATE rentals SET status = 'selesai', returned_at = ?, payment = ?, zone_fee = ?, late_fee = ?, total = ? WHERE id = ? AND status = 'aktif'",
            )->execute([$ts, $payment, $p['zone'], $p['late'], $p['total'], $rental['id']]);
            $this->db->prepare("UPDATE units SET status = 'tersedia' WHERE id = ? AND status = 'disewa'")->execute([$rental['unit_id']]);
            $this->db->prepare('UPDATE unit_live SET in_zone = 1, out_since = NULL, overspeed_count = 0 WHERE unit_id = ?')->execute([$rental['unit_id']]);
            $ins = $this->db->prepare('INSERT INTO risk_events (renter_id, rental_id, kind, points, created_at) VALUES (?, ?, ?, ?, ?)');
            foreach ($p['risk'] as $ev) {
                $ins->execute([$rental['renter_id'], $rental['id'], $ev['kind'], $ev['points'], $ts]);
            }
            $this->db->prepare('UPDATE renters SET risk_score = (SELECT COALESCE(SUM(points), 0) FROM risk_events WHERE renter_id = ?) WHERE id = ?')
                ->execute([$rental['renter_id'], $rental['renter_id']]);
            // Alert terbuka transaksi ini ikut ditutup: unit sudah di garasi.
            $this->db->prepare('UPDATE alerts SET ack_at = ? WHERE rental_id = ? AND ack_at IS NULL')->execute([$ts, $rental['id']]);
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();

            throw $e;
        }

        return $p;
    }
}
