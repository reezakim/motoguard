<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Integration;

final class ReplayTest extends DbTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        putenv('APP_ENV=dev');
        putenv('GPS_TRACKING=true');
        putenv('DEMO_SIM=true');
    }

    protected function tearDown(): void
    {
        putenv('APP_ENV');
        putenv('GPS_TRACKING');
        putenv('DEMO_SIM');
        parent::tearDown();
    }

    public function testTrackReturnsPointsWithoutOutliersAndEvents(): void
    {
        $this->login();
        $this->unit(1);
        // FixedClock = 2026-12-09 08:00:00Z
        self::pdo()->exec("INSERT INTO positions (device_id, unit_id, recorded_at, lat, lng, speed_kmh, attrs) VALUES
            ('sim-01', 1, '2026-12-09 07:40:00', -6.90, 107.60, 30, NULL),
            ('sim-01', 1, '2026-12-09 07:45:00', -6.89, 107.55, 45, NULL),
            ('sim-01', 1, '2026-12-09 07:46:00', -6.00, 106.00, 0, '{\"outlier\": true}'),
            ('sim-01', 1, '2026-12-09 07:50:00', -6.88, 107.54, 80, NULL),
            ('sim-01', 1, '2026-12-09 07:20:00', -6.91, 107.61, 20, NULL)");
        self::pdo()->exec("INSERT INTO alerts (unit_id, type, severity, message, data, created_at) VALUES
            (1, 'geofence_exit', 'bahaya', 'keluar', '{\"lat\": -6.889, \"lng\": 107.548}', '2026-12-09 07:46:30')");

        [$st, $b] = $this->api('GET', '/api/units/1/track?mins=30');
        self::assertSame(200, $st);
        self::assertSame([30, 45, 80], array_column($b['points'], 3), 'urut waktu, tanpa outlier, dalam 30 mnt');
        self::assertSame('geofence_exit', $b['events'][0]['type']);
        self::assertSame(-6.889, $b['events'][0]['lat']);

        [, $b] = $this->api('GET', '/api/units/1/track?to=2026-12-09T07:45:00Z&mins=60');
        self::assertCount(3, $b['points']);
        self::assertSame([], $b['events']);
        self::assertSame(422, $this->api('GET', '/api/units/1/track?mins=99999')[0]);
        self::assertSame(404, $this->api('GET', '/api/units/9/track')[0]);
        self::assertSame(200, $this->request('GET', '/replay')->status);
    }
}
