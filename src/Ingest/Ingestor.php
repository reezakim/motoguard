<?php

declare(strict_types=1);

namespace MotoGuard\Ingest;

use MotoGuard\Domain\Ingest\Outlier;
use MotoGuard\Domain\Ingest\Packet;
use MotoGuard\Repo\DeviceRepo;
use MotoGuard\Repo\PositionRepo;
use MotoGuard\Repo\UnitLiveRepo;
use MotoGuard\Rules\PacketRules;
use MotoGuard\Support\Clock;
use PDO;

/** Simpan paket posisi: device terdaftar → rate limit → outlier/basi → positions + aturan sinkron (alerts) + unit_live + last_seen. */
final class Ingestor
{
    public const MAX_PER_SEC = 2;
    /** Toleransi jam HP yang sedikit lebih lambat dari server. */
    public const CLOCK_SKEW_SEC = 60;

    private DeviceRepo $devices;
    private PositionRepo $positions;
    private UnitLiveRepo $live;
    private PacketRules $rules;

    public function __construct(private PDO $db, private Clock $clock, int $overspeedKmh = 70, private bool $allowTrackers = false)
    {
        $this->rules = new PacketRules($db, $overspeedKmh);
        $this->devices = new DeviceRepo($db);
        $this->positions = new PositionRepo($db);
        $this->live = new UnitLiveRepo($db);
    }

    public function ingest(Packet $p): IngestResult
    {
        $device = $this->devices->find($p->deviceId) ?? throw new UnknownDevice($p->deviceId);
        // HP penyewa: hanya selama sewanya aktif. Alat lain (simulator) hanya di mode demo.
        $allowed = !$device['revoked'] && ($device['kind'] === 'phone' ? $device['rental_status'] === 'aktif' : $this->allowTrackers);
        if (!$allowed) {
            throw new UnknownDevice($p->deviceId);
        }
        $unitId = $device['unit_id'];
        $now = $this->clock->now();
        // Pelacakan hanya selama sewa: titik yang direkam sebelum HP dipasang tidak disimpan.
        // Jawaban tetap 200 agar aplikasi menghapusnya dari antrean, bukan mengirim ulang.
        if ($device['kind'] === 'phone') {
            $boundAt = new \DateTimeImmutable($device['created_at'], new \DateTimeZone('UTC'));
            if ($p->recordedAt < $boundAt->modify('-' . self::CLOCK_SKEW_SEC . ' seconds')) {
                return new IngestResult(IngestResult::BEFORE_TRACKING, $p->deviceId, $unitId);
            }
        }

        if ($this->positions->countReceivedSince($p->deviceId, $now->modify('-1 second')) >= self::MAX_PER_SEC) {
            return new IngestResult(IngestResult::RATE_LIMITED, $p->deviceId, $unitId);
        }

        $status = IngestResult::STORED;
        $current = $unitId === null ? null : $this->live->find($unitId);
        if ($current !== null && $current['recorded_at'] !== null && $current['lat'] !== null) {
            $lastAt = new \DateTimeImmutable((string) $current['recorded_at'], new \DateTimeZone('UTC'));
            if ($p->recordedAt <= $lastAt) {
                $status = IngestResult::STALE;
            } elseif (Outlier::isOutlier((float) $current['lat'], (float) $current['lng'], $lastAt, $p)
                && !$this->confirmsPreviousJump($p)) {
                $status = IngestResult::OUTLIER;
                $p = $p->withAttrs(['outlier' => true]);
            }
        }

        $this->db->beginTransaction();
        try {
            $id = $this->positions->insert($p, $unitId, $now);
            $this->devices->touch($p->deviceId, $now);
            if ($unitId !== null && $status === IngestResult::STORED) {
                $this->live->applyPacket($unitId, $p, $this->rules->onPacket($unitId, $p, $current, $now, $device['kind'] === 'phone'), $now);
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }

        return new IngestResult($status, $p->deviceId, $unitId, $id);
    }

    /**
     * Lompatan dianggap nyata (perangkat pindah saat mati/senyap) bila paket sebelumnya juga outlier
     * dan paket ini konsisten dengannya.
     */
    private function confirmsPreviousJump(Packet $p): bool
    {
        $prev = $this->positions->last($p->deviceId);
        if ($prev === null || !$prev['outlier']) {
            return false;
        }

        return !Outlier::isOutlier($prev['lat'], $prev['lng'], $prev['recorded_at'], $p)
            && Outlier::impliedKmh($prev['lat'], $prev['lng'], $prev['recorded_at'], $p) !== null;
    }
}
