<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Integration;

use MotoGuard\Http\Request;
use MotoGuard\Rules\PacketRules;
use MotoGuard\Support\FixedClock;

final class PacketRulesTest extends DbTestCase
{
    private int $t0;
    private int $i = 0;

    protected function setUp(): void
    {
        parent::setUp();
        putenv('APP_ENV=dev');
        putenv('GPS_TRACKING=true');
        putenv('DEMO_SIM=true');
        PacketRules::forgetZones();
        $this->t0 = $this->clock->now()->getTimestamp();
        $this->unit(1);
        self::pdo()->exec('UPDATE unit_live SET lat = NULL, lng = NULL'); // tanpa posisi awal → paket pertama bukan outlier
        $box = json_encode(['type' => 'Polygon', 'coordinates' => [[[107.55, -6.95], [107.65, -6.95], [107.65, -6.85], [107.55, -6.85], [107.55, -6.95]]]]);
        self::pdo()->prepare("INSERT INTO zones (id, name, kind, polygon, is_default) VALUES (1, 'Kota Bandung', 'izin', ?, 1)")->execute([$box]);
        self::pdo()->exec("INSERT INTO renters (id, code, name, nik_hmac, nik_masked, phone_hmac, phone_masked, gender, birth_date) VALUES (1, 'PNY-001', 'Dadang', 'h', 'm', 'h', 'm', 'L', '1990-01-01')");
    }

    protected function tearDown(): void
    {
        putenv('APP_ENV');
        putenv('GPS_TRACKING');
        putenv('DEMO_SIM');
        parent::tearDown();
    }

    private function rent(string $end = '+1 day'): void
    {
        $now = $this->clock->now();
        self::pdo()->prepare("INSERT INTO rentals (id, code, unit_id, renter_id, zone_id, start_at, end_at, status, daily_rate) VALUES (1, 'TRX-1', 1, 1, 1, ?, ?, 'aktif', 100000)")
            ->execute([$now->modify('-1 hour')->format('Y-m-d H:i:s'), $now->modify($end)->format('Y-m-d H:i:s')]);
    }

    /**
     * Kirim paket tiap 5 dtk (jam palsu ikut maju).
     *
     * @param array<string, mixed> $extra
     */
    private function send(float $lat, float $lng, int $kmh, array $extra = []): void
    {
        $t = $this->t0 + 5 * ++$this->i;
        $this->clock = new FixedClock(new \DateTimeImmutable('@' . $t));
        $res = $this->app()->kernel()->handle(new Request(
            'GET',
            '/ingest/osmand',
            ['id' => 'sim-01', 'lat' => $lat, 'lon' => $lng, 'timestamp' => $t, 'speed' => $kmh / 1.852, 'bearing' => 90] + $extra,
        ));
        self::assertSame(200, $res->status, $res->body);
    }

    /** @return list<string> */
    private function alertTypes(): array
    {
        return self::pdo()->query('SELECT type FROM alerts ORDER BY id')->fetchAll(\PDO::FETCH_COLUMN);
    }

    private function state(): string
    {
        return (string) self::pdo()->query('SELECT live_state FROM unit_live WHERE unit_id = 1')->fetchColumn();
    }

    public function testExitOnceOverspeedOnceThenReturn(): void
    {
        $this->rent();
        $this->send(-6.90, 107.640, 40);
        // Keluar ke timur; tiap ~150 m.
        foreach ([107.6505, 107.652, 107.6535, 107.655] as $lng) {
            $this->send(-6.90, $lng, 40);
        }
        self::assertSame(['geofence_exit'], $this->alertTypes(), 'satu alert per kejadian, bukan per paket');
        self::assertSame('luar_zona', $this->state());
        self::assertNotNull(self::pdo()->query('SELECT out_since FROM unit_live')->fetchColumn());

        foreach ([85, 88, 90, 92, 95] as $kmh) {
            $this->send(-6.90, 107.656, $kmh);
        }
        self::assertSame(['geofence_exit', 'overspeed'], $this->alertTypes());
        self::assertSame('luar_zona', $this->state(), 'luar zona lebih gawat dari ngebut');

        foreach ([107.654, 107.652, 107.650, 107.6485] as $lng) {
            $this->send(-6.90, $lng, 40);
        }
        self::assertSame(['geofence_exit', 'overspeed', 'geofence_return'], $this->alertTypes());
        self::assertSame('bergerak', $this->state());
        $msg = (string) self::pdo()->query("SELECT message FROM alerts WHERE type = 'geofence_return'")->fetchColumn();
        self::assertStringNotContainsString('R4', $msg, 'tidak ada biaya zona otomatis');
        // Keluar di paket ke-2 (≥ 30 m dari batas), kembali 50 dtk kemudian → 0,8 mnt diakumulasi ke transaksi.
        self::assertEqualsWithDelta(0.8, (float) self::pdo()->query('SELECT zone_minutes FROM rentals WHERE id = 1')->fetchColumn(), 0.05);
        self::assertSame('1', (string) self::pdo()->query("SELECT rental_id FROM alerts WHERE type = 'overspeed'")->fetchColumn());
    }

    public function testNotRentedNoAlerts(): void
    {
        $this->send(-6.90, 107.70, 90);
        $this->send(-6.90, 107.701, 90);
        $this->send(-6.90, 107.702, 90);
        self::assertSame([], $this->alertTypes());
        self::assertSame('bergerak', $this->state());
    }

    public function testLateRentalShowsAsLate(): void
    {
        $this->rent('-2 minutes');
        $this->send(-6.90, 107.60, 30);
        self::assertSame('telat', $this->state());
        self::assertSame([], $this->alertTypes());
    }

    public function testSignalBackClosesTheSignalLostAlertInsteadOfAddingOne(): void
    {
        $this->rent();
        $this->send(-6.90, 107.60, 30);
        $rental = (int) self::pdo()->query('SELECT id FROM rentals LIMIT 1')->fetchColumn();
        $alerts = new \MotoGuard\Repo\AlertRepo(self::pdo());
        $alerts->signalLost(1, $rental, 'D 1001 AB tidak mengirim sinyal 10 mnt.', [], $this->clock->now());
        self::pdo()->exec("UPDATE unit_live SET live_state = 'sinyal_hilang'");

        $this->send(-6.90, 107.601, 30);

        self::assertSame(['signal_lost'], $this->alertTypes());
        self::assertNotNull(self::pdo()->query('SELECT ack_at FROM alerts')->fetchColumn(), 'ditutup sistem');
        self::assertStringStartsWith('Sinyal kembali', (string) self::pdo()->query("SELECT note FROM alert_actions WHERE action = 'sinyal_kembali'")->fetchColumn());
        self::assertSame('bergerak', $this->state());
    }
}
