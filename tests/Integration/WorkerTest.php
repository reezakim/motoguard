<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Integration;

use MotoGuard\Support\FixedClock;
use MotoGuard\Worker\Worker;

final class WorkerTest extends DbTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->unit(1, 'disewa');
        self::pdo()->exec("INSERT INTO renters (id, code, name, nik_hmac, nik_masked, phone_hmac, phone_masked, gender, birth_date) VALUES (1, 'PNY-001', 'Dadang', 'h', 'm', 'h', 'm', 'L', '1990-01-01')");
    }

    private function rent(string $endUtc): void
    {
        self::pdo()->prepare("INSERT INTO rentals (id, code, unit_id, renter_id, start_at, end_at, status, daily_rate) VALUES (1, 'TRX-1', 1, 1, '2026-12-09 00:00', ?, 'aktif', 1)")->execute([$endUtc]);
    }

    private function worker(string $nowUtc, bool $legacy = false): Worker
    {
        return new Worker(self::pdo(), new FixedClock($nowUtc), 60, 600, $legacy);
    }

    /** @return list<string> */
    private function types(): array
    {
        return self::pdo()->query('SELECT type FROM alerts ORDER BY id')->fetchAll(\PDO::FETCH_COLUMN);
    }

    public function testProductionWorkerDetectsOverdueWithoutGpsAlerts(): void
    {
        $this->rent('2026-12-09 07:58');
        // Walaupun tidak ada sinyal GPS selama > 60 dtk, mode produksi TIDAK membuat signal_lost atau theft_suspect.
        $w = $this->worker('2026-12-09 08:05:00', false);
        $res = $w->tick();
        self::assertSame(1, $res['overdue']);
        self::assertSame(0, $res['signal_lost']);
        self::assertSame(0, $res['theft_suspect']);
        self::assertSame(['overdue'], $this->types());
        // Tick ulang tidak menggandakan alert overdue.
        self::assertSame(0, $w->tick()['overdue']);
    }

    public function testLegacyModeSignalLostAndTheftPatternOnlyWhenExplicitlyEnabled(): void
    {
        $this->rent('2026-12-09 09:30');
        self::pdo()->exec("UPDATE unit_live SET in_zone = 0, out_since = '2026-12-09 07:50', live_state = 'luar_zona'");
        $this->worker('2026-12-09 08:02:00', true)->tick();
        self::assertSame(['signal_lost', 'theft_suspect'], $this->types());
        self::assertSame('kritis', self::pdo()->query("SELECT severity FROM alerts WHERE type = 'theft_suspect'")->fetchColumn());
    }

    public function testEscalationAfterTenMinutesLogsAction(): void
    {
        self::pdo()->exec("INSERT INTO alerts (id, unit_id, type, severity, message, created_at, escalation_level) VALUES
            (1, 1, 'overdue', 'bahaya', 'x', '2026-12-09 07:50:00', 1), (2, 1, 'kendala_komunikasi', 'peringatan', 'y', '2026-12-09 07:55:00', 1),
            (3, 1, 'laporan_manual', 'info', 'z', '2026-12-09 07:00:00', 1)");
        self::assertSame(1, $this->worker('2026-12-09 08:00:00', false)->tick()['escalated']);
        self::assertSame(['kritis', 2], array_values(self::pdo()->query('SELECT severity, escalation_level FROM alerts WHERE id = 1')->fetch(\PDO::FETCH_NUM)));
        self::assertSame(1, (int) self::pdo()->query("SELECT COUNT(*) FROM alert_actions WHERE alert_id = 1 AND action = 'eskalasi' AND user_id IS NULL")->fetchColumn());
        self::assertSame(1, $this->worker('2026-12-09 08:05:00', false)->tick()['escalated']);
        self::assertSame(0, $this->worker('2026-12-09 09:00:00', false)->tick()['escalated']);
    }

    public function testPrunesOldPositionsInLegacyMode(): void
    {
        self::pdo()->exec("INSERT INTO positions (device_id, unit_id, recorded_at, lat, lng) VALUES ('sim-01', 1, '2026-11-01 00:00', -6.9, 107.6), ('sim-01', 1, '2026-12-09 07:59', -6.9, 107.6)");
        self::assertSame(1, $this->worker('2026-12-09 08:00:00', true)->tick()['pruned']);
    }
}
