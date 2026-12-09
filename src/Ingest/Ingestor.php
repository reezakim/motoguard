<?php

declare(strict_types=1);

namespace MotoGuard\Ingest;

use MotoGuard\Domain\Ingest\Outlier;
use MotoGuard\Domain\Ingest\Packet;
use MotoGuard\Repo\DeviceRepo;
use MotoGuard\Repo\PositionRepo;
use MotoGuard\Repo\UnitLiveRepo;
use MotoGuard\Support\Clock;
use PDO;

/** Simpan paket posisi: device terdaftar → rate limit → outlier/basi → positions + unit_live + last_seen. */
final class Ingestor
{
    public const MAX_PER_SEC = 2;

    private DeviceRepo $devices;
    private PositionRepo $positions;
    private UnitLiveRepo $live;

    public function __construct(private PDO $db, private Clock $clock)
    {
        $this->devices = new DeviceRepo($db);
        $this->positions = new PositionRepo($db);
        $this->live = new UnitLiveRepo($db);
    }

    public function ingest(Packet $p): IngestResult
    {
        $device = $this->devices->find($p->deviceId) ?? throw new UnknownDevice($p->deviceId);
        $unitId = $device['unit_id'];
        $now = $this->clock->now();

        if ($this->positions->countReceivedSince($p->deviceId, $now->modify('-1 second')) >= self::MAX_PER_SEC) {
            return new IngestResult(IngestResult::RATE_LIMITED, $p->deviceId, $unitId);
        }

        $status = IngestResult::STORED;
        $current = $unitId === null ? null : $this->live->find($unitId);
        if ($current !== null && $current['recorded_at'] !== null && $current['lat'] !== null) {
            $lastAt = new \DateTimeImmutable((string) $current['recorded_at'], new \DateTimeZone('UTC'));
            if ($p->recordedAt <= $lastAt) {
                $status = IngestResult::STALE;
            } elseif (Outlier::isOutlier((float) $current['lat'], (float) $current['lng'], $lastAt, $p)) {
                $status = IngestResult::OUTLIER;
                $p = $p->withAttrs(['outlier' => true]);
            }
        }

        $this->db->beginTransaction();
        try {
            $id = $this->positions->insert($p, $unitId, $now);
            $this->devices->touch($p->deviceId, $now);
            if ($unitId !== null && $status === IngestResult::STORED) {
                $this->live->applyPacket($unitId, $p, $current === null ? null : (string) $current['live_state']);
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }

        return new IngestResult($status, $p->deviceId, $unitId, $id);
    }
}
