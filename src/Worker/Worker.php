<?php

declare(strict_types=1);

namespace MotoGuard\Worker;

use MotoGuard\Domain\Geo;
use MotoGuard\Domain\Places;
use MotoGuard\Repo\AlertRepo;
use MotoGuard\Rules\Escalation;
use MotoGuard\Rules\LiveState;
use MotoGuard\Rules\SignalLost;
use MotoGuard\Rules\TheftPattern;
use MotoGuard\Support\Clock;
use MotoGuard\Support\Log;
use MotoGuard\Support\Seeder;
use PDO;

/**
 * Aturan berbasis waktu (tiap tick, default 5 dtk): telat (R5), sinyal hilang, eskalasi,
 * pola pelarian, sinkron live_state, retensi positions (tiap jam).
 */
final class Worker
{
    public const PRUNE_DAYS = 30;

    private AlertRepo $alerts;
    private ?int $lastPruneHour = null;

    public function __construct(
        private PDO $db,
        private Clock $clock,
        private int $signalLostSec = 60,
        private int $escalateSec = 600,
        private bool $gpsTracking = false,
    ) {
        $this->alerts = new AlertRepo($db);
    }

    private static function utc(?string $s): ?\DateTimeImmutable
    {
        return $s === null ? null : new \DateTimeImmutable($s, new \DateTimeZone('UTC'));
    }

    /** @return array<string, int> jumlah kejadian per jenis pada tick ini */
    public function tick(): array
    {
        $now = $this->clock->now();
        $n = ['signal_lost' => 0, 'overdue' => 0, 'theft_suspect' => 0, 'escalated' => 0, 'state' => 0, 'pruned' => 0, 'pruned_phone' => 0];
        $this->prune($now, $n);

        $n['overdue'] = $this->overdue($now);
        if (!$this->gpsTracking) {
            $n['escalated'] = $this->escalate($now);

            return $n;
        }
        $rows = $this->db->query(
            "SELECT u.id, u.plate, l.lat, l.lng, l.speed_kmh, l.ignition, l.recorded_at, l.in_zone, l.out_since,
                    l.overspeed_count, l.engine_cut, l.live_state,
                    x.id AS rental_id, x.end_at,
                    (SELECT d.kind FROM devices d WHERE d.unit_id = u.id AND d.revoked_at IS NULL
                       ORDER BY d.kind = 'phone' DESC LIMIT 1) AS device_kind
             FROM units u JOIN unit_live l ON l.unit_id = u.id
             LEFT JOIN rentals x ON x.unit_id = u.id AND x.status = 'aktif'
             WHERE u.status <> 'nonaktif'",
        )->fetchAll();

        foreach ($rows as $r) {
            $unitId = (int) $r['id'];
            $rentalId = $r['rental_id'] !== null ? (int) $r['rental_id'] : null;
            $plate = (string) $r['plate'] . ($r['device_kind'] === 'phone' ? ' (HP penyewa)' : '');
            $last = self::utc($r['recorded_at']);
            // Tanpa perangkat terpasang tidak ada sinyal yang bisa "hilang".
            $lost = $r['device_kind'] !== null && SignalLost::isLost($last, $now, $this->signalLostSec);
            $endAt = self::utc($r['end_at']);
            $late = $rentalId !== null && $endAt !== null && $endAt < $now;
            $where = $r['lat'] !== null ? Places::describe((float) $r['lat'], (float) $r['lng']) : 'posisi belum diketahui';
            $pos = ['lat' => $r['lat'] !== null ? (float) $r['lat'] : null, 'lng' => $r['lng'] !== null ? (float) $r['lng'] : null];

            if ($rentalId !== null) {
                if ($lost && $r['live_state'] !== 'sinyal_hilang') {
                    $sec = $now->getTimestamp() - ($last?->getTimestamp() ?? $now->getTimestamp());
                    $this->alerts->create(
                        $unitId,
                        $rentalId,
                        'signal_lost',
                        'bahaya',
                        sprintf('%s tidak mengirim sinyal %s. Posisi terakhir %s.', $plate, self::dur($sec), $where),
                        $pos,
                        $now,
                    );
                    ++$n['signal_lost'];
                }
                if ($lost && !$this->alerts->existsForRental($rentalId, 'theft_suspect')) {
                    $dueSoon = $endAt !== null && TheftPattern::dueSoon($endAt, $now);
                    if (TheftPattern::matches(true, !(bool) $r['in_zone'], $this->movingAway($unitId), $dueSoon)) {
                        $this->alerts->create(
                            $unitId,
                            $rentalId,
                            'theft_suspect',
                            'kritis',
                            sprintf(
                                '%s curiga dibawa kabur: sinyal hilang %s%s. Hubungi penyewa.',
                                $plate,
                                $where,
                                $late ? ', sewa sudah lewat jatuh tempo' : ', mendekati jatuh tempo',
                            ),
                            $pos,
                            $now,
                        );
                        ++$n['theft_suspect'];
                    }
                }
            }

            // Sinkron status (sinyal hilang / telat tidak datang dari paket).
            $motion = LiveState::motion((int) $r['speed_kmh'], $r['ignition'] === null ? null : (bool) $r['ignition']);
            $state = LiveState::derive(
                (bool) $r['engine_cut'],
                $lost,
                $rentalId !== null && !(bool) $r['in_zone'],
                $rentalId !== null && (int) $r['overspeed_count'] >= 3,
                $late,
                $motion,
            );
            if ($state !== $r['live_state']) {
                $this->db->prepare('UPDATE unit_live SET live_state = ?, updated_at = ? WHERE unit_id = ?')
                    ->execute([$state, $now->format('Y-m-d H:i:s.v'), $unitId]);
                ++$n['state'];
            }
        }

        $n['escalated'] = $this->escalate($now);
        return $n;
    }

    /**
     * Retensi, sekali per jam, juga saat pelacakan dimatikan. Posisi HP penyewa: 30 hari setelah sewanya
     * selesai (saat perangkat dicabut). Posisi perangkat lain: umur 30 hari.
     *
     * @param array<string, int> $n
     */
    private function prune(\DateTimeImmutable $now, array &$n): void
    {
        $hour = (int) floor($now->getTimestamp() / 3600);
        if ($this->lastPruneHour === $hour) {
            return;
        }
        $this->lastPruneHour = $hour;
        $cutoff = $now->modify('-' . self::PRUNE_DAYS . ' days')->format('Y-m-d H:i:s.v');
        $del = $this->db->prepare(
            "DELETE FROM positions WHERE recorded_at < ?
             AND device_id NOT IN (SELECT id FROM devices WHERE kind = 'phone') LIMIT 50000",
        );
        $del->execute([$cutoff]);
        $n['pruned'] = $del->rowCount();
        $del = $this->db->prepare(
            "DELETE FROM positions WHERE device_id IN (SELECT id FROM devices WHERE kind = 'phone' AND revoked_at < ?) LIMIT 50000",
        );
        $del->execute([$cutoff]);
        $n['pruned_phone'] = $del->rowCount();
        if ($n['pruned_phone'] > 0) {
            Log::info('worker: posisi HP penyewa dihapus', ['jumlah' => $n['pruned_phone'], 'retensi_hari' => self::PRUNE_DAYS]);
        }
    }

    /** Keterlambatan murni dari `rentals.end_at`, dengan atau tanpa pelacakan. */
    private function overdue(\DateTimeImmutable $now): int
    {
        $active = $this->db->query(
            "SELECT x.id AS rental_id, x.unit_id, x.end_at, u.plate, l.lat, l.lng
             FROM rentals x JOIN units u ON u.id = x.unit_id LEFT JOIN unit_live l ON l.unit_id = u.id
             WHERE x.status = 'aktif'",
        )->fetchAll();
        $n = 0;
        foreach ($active as $r) {
            $rentalId = (int) $r['rental_id'];
            $endAt = self::utc((string) $r['end_at']);
            if ($endAt === null || $endAt >= $now || $this->alerts->existsForRental($rentalId, 'overdue')) {
                continue;
            }
            $this->alerts->create(
                (int) $r['unit_id'],
                $rentalId,
                'overdue',
                'peringatan',
                sprintf('%s lewat jatuh tempo (%s WIB) dan belum dikembalikan.', (string) $r['plate'], wib($endAt, 'd/m H:i')),
                $r['lat'] !== null ? ['lat' => (float) $r['lat'], 'lng' => (float) $r['lng']] : [],
                $now,
            );
            ++$n;
        }

        return $n;
    }

    /** Level 1 → 2 setelah batas tanpa ack; severity naik satu; dicatat di alert_actions (sistem). */
    private function escalate(\DateTimeImmutable $now): int
    {
        $st = $this->db->prepare(
            "SELECT id, severity, escalation_level, created_at FROM alerts
             WHERE ack_at IS NULL AND severity <> 'info' AND escalation_level < ? AND created_at <= ?",
        );
        $st->execute([Escalation::MAX_LEVEL, $now->modify("-{$this->escalateSec} seconds")->format('Y-m-d H:i:s.v')]);
        $n = 0;
        foreach ($st->fetchAll() as $a) {
            if (!Escalation::due((string) $a['severity'], (int) $a['escalation_level'], null, self::utc($a['created_at']) ?? $now, $now, $this->escalateSec)) {
                continue;
            }
            $sev = Escalation::raise((string) $a['severity']);
            $this->db->prepare('UPDATE alerts SET escalation_level = 2, severity = ? WHERE id = ?')->execute([$sev, $a['id']]);
            $this->db->prepare('INSERT INTO alert_actions (alert_id, user_id, action, note, created_at) VALUES (?, NULL, ?, ?, ?)')
                ->execute([$a['id'], 'eskalasi', sprintf('Otomatis: %d mnt tanpa tanggapan → %s, severity %s', intdiv($this->escalateSec, 60), Escalation::LEVELS[2], $sev), $now->format('Y-m-d H:i:s.v')]);
            ++$n;
        }

        return $n;
    }

    /** Jarak ke garasi bertambah antara posisi ±2 mnt sebelum posisi terakhir dan posisi terakhir. */
    private function movingAway(int $unitId): bool
    {
        $st = $this->db->prepare("SELECT lat, lng, recorded_at FROM positions WHERE unit_id = ? AND JSON_EXTRACT(COALESCE(attrs, '{}'), '$.outlier') IS NULL ORDER BY recorded_at DESC LIMIT 1");
        $st->execute([$unitId]);
        $last = $st->fetch();
        if ($last === false) {
            return false;
        }
        $st = $this->db->prepare('SELECT lat, lng FROM positions WHERE unit_id = ? AND recorded_at <= ? ORDER BY recorded_at DESC LIMIT 1');
        $st->execute([$unitId, (self::utc($last['recorded_at']) ?? $this->clock->now())->modify('-120 seconds')->format('Y-m-d H:i:s.v')]);
        $before = $st->fetch();
        [$gLat, $gLng] = Seeder::GARAGE;
        $d = static fn(array $p): float => Geo::haversine((float) $p['lat'], (float) $p['lng'], $gLat, $gLng);

        return TheftPattern::movingAway($before === false ? null : $d($before), $d($last));
    }

    private static function dur(int $sec): string
    {
        return $sec < 120 ? "{$sec} dtk" : (intdiv($sec, 60) . ' mnt');
    }
}
