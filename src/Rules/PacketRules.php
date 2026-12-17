<?php

declare(strict_types=1);

namespace MotoGuard\Rules;

use MotoGuard\Domain\Ingest\Packet;
use MotoGuard\Domain\Places;
use MotoGuard\Repo\AlertRepo;
use PDO;

/**
 * Aturan sinkron saat paket posisi masuk (dalam transaksi ingest): geofence (R4), ngebut,
 * sinyal kembali. Menghasilkan kolom unit_live berikutnya; alert sekali per kejadian.
 */
final class PacketRules
{
    /** @var array<int, array<string, mixed>> */
    private static array $zones = [];
    private AlertRepo $alerts;

    public function __construct(private PDO $db, private int $overspeedKmh = 70)
    {
        $this->alerts = new AlertRepo($db);
    }

    /** @return array<string, mixed>|null */
    private function zone(int $id): ?array
    {
        if (!isset(self::$zones[$id])) {
            $st = $this->db->prepare('SELECT name, polygon FROM zones WHERE id = ?');
            $st->execute([$id]);
            $z = $st->fetch();
            if ($z === false) {
                return null;
            }
            self::$zones[$id] = ['name' => (string) $z['name'], 'geometry' => json_decode((string) $z['polygon'], true)];
        }

        return self::$zones[$id];
    }

    public static function forgetZones(): void
    {
        self::$zones = [];
    }

    /**
     * @param array<string, mixed>|null $current baris unit_live sebelum paket
     *
     * @return array{in_zone: bool, out_since: ?string, overspeed_count: int, live_state: string}
     */
    public function onPacket(int $unitId, Packet $p, ?array $current, \DateTimeImmutable $now, bool $isPhone = false): array
    {
        $st = $this->db->prepare(
            "SELECT u.plate, x.id AS rental_id, x.zone_id, x.end_at FROM units u
             LEFT JOIN rentals x ON x.unit_id = u.id AND x.status = 'aktif' WHERE u.id = ? LIMIT 1",
        );
        $st->execute([$unitId]);
        $u = $st->fetch() ?: ['plate' => '?', 'rental_id' => null, 'zone_id' => null, 'end_at' => null];
        // Yang terlacak bisa HP penyewa, bukan motornya: pesan alert harus menyebutnya.
        $plate = (string) $u['plate'] . ($isPhone ? ' (HP penyewa)' : '');
        $rentalId = $u['rental_id'] !== null ? (int) $u['rental_id'] : null;
        $where = Places::describe($p->lat, $p->lng);
        $at = $p->recordedAt > $now ? $now : $p->recordedAt;
        $pos = ['lat' => $p->lat, 'lng' => $p->lng, 'speed' => $p->speedKmh];

        $engineCut = (bool) ($current['engine_cut'] ?? false);
        $inZone = (bool) ($current['in_zone'] ?? true);
        $outSince = $current['out_since'] ?? null;
        $count = (int) ($current['overspeed_count'] ?? 0);
        $overspeed = false;
        $late = false;

        if (($current['live_state'] ?? null) === 'sinyal_hilang' && $rentalId !== null) {
            $this->alerts->create($unitId, $rentalId, 'signal_back', 'info', "{$plate} mengirim sinyal lagi {$where}.", $pos, $now);
        }

        if ($rentalId !== null) {
            $late = $u['end_at'] !== null && new \DateTimeImmutable((string) $u['end_at'], new \DateTimeZone('UTC')) < $now;
            $zone = $u['zone_id'] !== null ? $this->zone((int) $u['zone_id']) : null;
            if ($zone !== null && is_array($zone['geometry'])) {
                $g = Geofence::evaluate($inZone, $p->lat, $p->lng, $zone['geometry']);
                if ($g['event'] === 'exit') {
                    $outSince = $at->format('Y-m-d H:i:s.v');
                    $km = $g['distance_m'] < 1000 ? round($g['distance_m']) . ' m' : number_format($g['distance_m'] / 1000, 1, ',', '.') . ' km';
                    $this->alerts->create(
                        $unitId,
                        $rentalId,
                        'geofence_exit',
                        'bahaya',
                        "{$plate} keluar zona {$zone['name']} {$where} ({$km} dari batas).",
                        $pos + ['distance_m' => round($g['distance_m'])],
                        $at,
                    );
                } elseif ($g['event'] === 'return') {
                    $min = $outSince !== null ? ($at->getTimestamp() - (new \DateTimeImmutable((string) $outSince, new \DateTimeZone('UTC')))->getTimestamp()) / 60 : 0;
                    $this->alerts->create(
                        $unitId,
                        $rentalId,
                        'geofence_return',
                        'info',
                        sprintf('%s kembali ke zona setelah %d mnt.', $plate, (int) ceil($min)),
                        $pos + ['minutes' => round($min, 1)],
                        $at,
                    );
                    $this->db->prepare('UPDATE rentals SET zone_minutes = zone_minutes + ? WHERE id = ?')->execute([round($min, 1), $rentalId]);
                    $outSince = null;
                }
                $inZone = $g['in_zone'];
            }

            $o = Overspeed::next($count, $p->speedKmh, $this->overspeedKmh, $this->alerts->lastAt($unitId, 'overspeed'), $now);
            $count = $o['count'];
            $overspeed = $o['active'];
            if ($o['alert']) {
                $this->alerts->create(
                    $unitId,
                    $rentalId,
                    'overspeed',
                    'peringatan',
                    "{$plate} ngebut {$p->speedKmh} km/j {$where} (batas {$this->overspeedKmh}).",
                    $pos,
                    $at,
                );
            }
            $prevBattery = isset($current['battery']) ? (int) $current['battery'] : null;
            if ($isPhone && PhoneBattery::shouldAlert($prevBattery, $p->battery, $p->charging, $this->alerts->existsForRental($rentalId, 'phone_battery_low'))) {
                $this->alerts->create(
                    $unitId,
                    $rentalId,
                    'phone_battery_low',
                    'peringatan',
                    "{$plate}: baterai tinggal {$p->battery}% dan tidak diisi. Posisi bisa berhenti masuk, hubungi penyewa.",
                    $pos,
                    $at,
                );
            }
        } else {
            // Tidak disewa (di garasi / dipindah petugas): aturan sewa tidak berlaku.
            $inZone = true;
            $outSince = null;
            $count = 0;
        }

        return [
            'in_zone' => $inZone,
            'out_since' => $outSince,
            'overspeed_count' => $count,
            'live_state' => LiveState::derive($engineCut, false, !$inZone, $overspeed, $late, LiveState::motion($p->speedKmh, $p->ignition)),
        ];
    }
}
