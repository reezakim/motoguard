<?php

declare(strict_types=1);

namespace MotoGuard\Rental;

use MotoGuard\Domain\Fees;
use MotoGuard\Http\HttpException;
use MotoGuard\Repo\DeviceRepo;
use MotoGuard\Rules\RiskScore;
use PDO;

/**
 * Pengembalian unit operasional (non-GPS):
 * - Hitung biaya dasar, denda keterlambatan dari timestamp (`end_at` vs `returned_at`),
 *   dan biaya tambahan manual yang wajib memiliki alasan & aktor.
 * - Tidak menghitung biaya luar zona GPS otomatis (R4 dihapus dari alur produksi).
 * - Tulis `risk_events` berbasis bukti transaksi/pemeriksaan petugas (R6) beserta sumber, alasan, dan pencatat.
 */
final class Returns
{
    public const CONDITIONS = [
        'baik' => 'Baik / normal',
        'rusak_ringan' => 'Rusak ringan',
        'rusak_berat' => 'Rusak berat (perlu perawatan)',
        'hilang_kelengkapan' => 'Kelengkapan kurang / hilang',
    ];

    public function __construct(private PDO $db) {}

    private static function utc(string $s): \DateTimeImmutable
    {
        return new \DateTimeImmutable($s, new \DateTimeZone('UTC'));
    }

    /**
     * Helper legacy (dipertahankan hanya untuk kompatibilitas unit test lama; tidak dipakai pada produksi).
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

    /**
     * Pratinjau pengembalian operasional non-GPS.
     *
     * @param array<string, mixed> $rental baris rentals
     *
     * @return array{base: int, zone: int, zone_minutes: float, late: int, late_hours: int, extra_fee: int, total: int, risk: list<array{kind: string, points: int, source: string, reason: string}>, score_before: int, score_after: int, suggest_blacklist: bool}
     */
    public function preview(
        array $rental,
        \DateTimeImmutable $at,
        string $payment = 'lunas',
        int $extraFee = 0,
        string $condition = 'baik',
    ): array {
        $lateH = Fees::lateHours(self::utc((string) $rental['end_at']), $at);
        $late = Fees::late(self::utc((string) $rental['end_at']), $at, (int) $rental['daily_rate']);
        $base = (int) $rental['base_fee'];
        $extraFee = max(0, $extraFee);

        // R6 berbasis peristiwa yang dapat dibuktikan dari transaksi & pemeriksaan petugas (tanpa sinyal GPS).
        $risk = RiskScore::eventsForOperationalReturn($lateH, $payment, $condition);

        $st = $this->db->prepare('SELECT COALESCE(SUM(points), 0) FROM risk_events WHERE renter_id = ?');
        $st->execute([$rental['renter_id']]);
        $before = (int) $st->fetchColumn();
        $after = $before + array_sum(array_column($risk, 'points'));

        return [
            'base' => $base,
            'zone' => 0,
            'zone_minutes' => 0.0,
            'late' => $late,
            'late_hours' => $lateH,
            'extra_fee' => $extraFee,
            'total' => $base + $late + $extraFee,
            'risk' => $risk,
            'score_before' => $before,
            'score_after' => $after,
            'suggest_blacklist' => RiskScore::suggestBlacklist($after),
        ];
    }

    /**
     * Selesaikan pengembalian unit: simpan kondisi, biaya keterlambatan, biaya tambahan manual beralasan, dan risk_events.
     *
     * @param array<string, mixed> $rental
     *
     * @return array{base: int, zone: int, zone_minutes: float, late: int, late_hours: int, extra_fee: int, total: int, risk: list<array{kind: string, points: int, source: string, reason: string}>, score_before: int, score_after: int, suggest_blacklist: bool}
     */
    public function complete(
        array $rental,
        \DateTimeImmutable $at,
        string $payment,
        int $extraFee = 0,
        ?string $extraFeeReason = null,
        ?int $actorUserId = null,
        string $condition = 'baik',
        ?string $returnNote = null,
        ?\DateTimeImmutable $processedAt = null,
    ): array {
        if ($rental['status'] !== 'aktif') {
            throw HttpException::conflict('Hanya sewa aktif yang bisa dikembalikan.');
        }
        $p = $this->preview($rental, $at, $payment, $extraFee, $condition);
        $ts = $at->format('Y-m-d H:i:s.v');
        $nextUnitStatus = $condition === 'rusak_berat' ? 'perawatan' : 'tersedia';

        $this->db->beginTransaction();
        try {
            $this->db->prepare(
                "UPDATE rentals
                 SET status = 'selesai', returned_at = ?, return_condition = ?, return_note = ?,
                     payment = ?, zone_fee = 0, late_fee = ?, extra_fee = ?, extra_fee_reason = ?, extra_fee_by = ?, total = ?
                 WHERE id = ? AND status = 'aktif'",
            )->execute([
                $ts,
                $condition,
                $returnNote !== null && $returnNote !== '' ? mb_substr($returnNote, 0, 500) : null,
                $payment,
                $p['late'],
                $p['extra_fee'],
                $p['extra_fee'] > 0 ? mb_substr((string) $extraFeeReason, 0, 500) : null,
                $p['extra_fee'] > 0 ? $actorUserId : null,
                $p['total'],
                $rental['id'],
            ]);
            $this->db->prepare("UPDATE units SET status = ? WHERE id = ? AND status = 'disewa'")
                ->execute([$nextUnitStatus, $rental['unit_id']]);

            $ins = $this->db->prepare(
                'INSERT INTO risk_events (renter_id, rental_id, kind, points, source, reason, recorded_by, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            );
            foreach ($p['risk'] as $ev) {
                $ins->execute([
                    $rental['renter_id'],
                    $rental['id'],
                    $ev['kind'],
                    $ev['points'],
                    $ev['source'],
                    $ev['reason'],
                    $actorUserId,
                    $ts,
                ]);
            }
            $this->db->prepare(
                'UPDATE renters SET risk_score = (SELECT COALESCE(SUM(points), 0) FROM risk_events WHERE renter_id = ?) WHERE id = ?',
            )->execute([$rental['renter_id'], $rental['renter_id']]);
            (new DeviceRepo($this->db))->revokeForRental((int) $rental['id'], $processedAt ?? $at);
            // Tutup alert terbuka terkait transaksi ini saat motor sudah dikembalikan.
            $this->db->prepare('UPDATE alerts SET ack_at = ?, ack_by = COALESCE(ack_by, ?) WHERE rental_id = ? AND ack_at IS NULL')
                ->execute([$ts, $actorUserId, $rental['id']]);
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();

            throw $e;
        }

        return $p;
    }
}
