<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Integration;

use MotoGuard\Http\Request;
use MotoGuard\Http\Response;

final class IngestTest extends DbTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        putenv('APP_ENV=dev');
        putenv('GPS_TRACKING=true');
        putenv('DEMO_SIM=true');
        $db = self::pdo();
        $db->exec("INSERT INTO units (id, code, plate, model, daily_rate) VALUES (1, 'MTR-001', 'D 4521 ABC', 'Honda Vario 160', 100000)");
        $db->exec("INSERT INTO devices (id, unit_id, kind) VALUES ('sim-01', 1, 'tracker'), ('lepas', NULL, 'tracker')");
    }

    protected function tearDown(): void
    {
        putenv('APP_ENV');
        putenv('GPS_TRACKING');
        putenv('DEMO_SIM');
        parent::tearDown();
    }

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $body
     * @param array<string, string> $headers
     */
    private function ingest(array $query, array $body = [], array $headers = [], string $method = 'GET', string $raw = ''): Response
    {
        return $this->app()->kernel()->handle(new Request($method, '/ingest/osmand', $query, $body, $headers, [], '10.0.0.5', $raw));
    }

    /** @return array<string, mixed> */
    private function live(): array
    {
        return self::pdo()->query('SELECT * FROM unit_live WHERE unit_id = 1')->fetch();
    }

    private function rows(string $table): int
    {
        return (int) self::pdo()->query("SELECT COUNT(*) FROM {$table}")->fetchColumn();
    }

    private function ts(int $secAgo = 0): string
    {
        return (string) ($this->clock->now()->getTimestamp() - $secAgo);
    }

    public function testQueryFormatStoresPositionAndLive(): void
    {
        $res = $this->ingest(['id' => 'sim-01', 'lat' => '-6.9218', 'lon' => '107.607', 'timestamp' => $this->ts(),
            'speed' => '20', 'bearing' => '45', 'batt' => '90', 'ignition' => 'true', 'scenario' => 'x']);
        self::assertSame(200, $res->status);
        self::assertSame('OK', $res->body);

        $pos = self::pdo()->query('SELECT * FROM positions')->fetch();
        self::assertSame(37, (int) $pos['speed_kmh']); // 20 knot = 37,04 km/j
        self::assertSame(1, (int) $pos['unit_id']);
        self::assertSame(['ignition' => true, 'scenario' => 'x'], json_decode($pos['attrs'], true));

        $live = $this->live();
        self::assertSame('-6.921800', (string) $live['lat']);
        self::assertSame('bergerak', $live['live_state']);
        self::assertSame(90, (int) $live['battery']);
        self::assertNotNull(self::pdo()->query("SELECT last_seen_at FROM devices WHERE id = 'sim-01'")->fetchColumn());
    }

    public function testJsonFormatViaRawBodyAndJsonReply(): void
    {
        $body = json_encode(['device_id' => 'sim-01', 'location' => [
            'timestamp' => $this->clock->now()->format('Y-m-d\TH:i:s.v\Z'),
            'coords' => ['latitude' => -6.9025, 'longitude' => 107.6187, 'speed' => 0.5, 'heading' => 10],
            'battery' => ['level' => 0.5, 'is_charging' => true],
        ]]);
        $res = $this->ingest([], [], ['accept' => 'application/json', 'content-type' => 'application/json'], 'POST', (string) $body);
        self::assertSame(200, $res->status);
        self::assertSame(['ok' => true, 'status' => 'stored'], $res->jsonBody());
        $live = $this->live();
        self::assertSame('parkir', $live['live_state']); // 0,5 m/s = 2 km/j
        self::assertSame(50, (int) $live['battery']);
    }

    public function testUnknownDeviceIs404(): void
    {
        $res = $this->ingest(['id' => 'hantu', 'lat' => '-6.9', 'lon' => '107.6']);
        self::assertSame(404, $res->status);
        self::assertSame('NOT_FOUND', $res->jsonBody()['error']['code']);
        self::assertSame(0, $this->rows('positions'));
    }

    public function testInvalidIs400WithFields(): void
    {
        $res = $this->ingest(['id' => 'sim-01', 'lat' => '-100', 'lon' => '107.6']);
        self::assertSame(400, $res->status);
        self::assertArrayHasKey('lat', $res->jsonBody()['error']['fields']);
    }

    public function testDeviceWithoutUnitStoresPositionOnly(): void
    {
        self::assertSame(200, $this->ingest(['deviceid' => 'lepas', 'lat' => '-6.9', 'lon' => '107.6'])->status);
        self::assertSame(1, $this->rows('positions'));
        self::assertSame(0, $this->rows('unit_live'));
    }

    public function testRateLimitIgnoresThirdPacketInOneSecond(): void
    {
        $q = ['id' => 'sim-01', 'lat' => '-6.9218', 'lon' => '107.607'];
        $h = ['accept' => 'application/json'];
        self::assertSame('stored', $this->ingest($q + ['timestamp' => $this->ts(3)], [], $h)->jsonBody()['status']);
        self::assertSame('stored', $this->ingest($q + ['timestamp' => $this->ts(2)], [], $h)->jsonBody()['status']);
        self::assertSame('rate_limited', $this->ingest($q + ['timestamp' => $this->ts(1)], [], $h)->jsonBody()['status']);
        self::assertSame(2, $this->rows('positions'));
        $this->clock->advance('+2 seconds');
        self::assertSame('stored', $this->ingest($q + ['timestamp' => $this->ts()], [], $h)->jsonBody()['status']);
    }

    public function testOutlierStoredButLiveUntouched(): void
    {
        $h = ['accept' => 'application/json'];
        $this->ingest(['id' => 'sim-01', 'lat' => '-6.9218', 'lon' => '107.607', 'timestamp' => $this->ts(2)], [], $h);
        $res = $this->ingest(['id' => 'sim-01', 'lat' => '-6.8430', 'lon' => '107.476', 'timestamp' => $this->ts()], [], $h);
        self::assertSame('outlier', $res->jsonBody()['status']);
        self::assertSame('-6.921800', (string) $this->live()['lat']);
        $attrs = self::pdo()->query('SELECT attrs FROM positions ORDER BY id DESC LIMIT 1')->fetchColumn();
        self::assertSame(['outlier' => true], json_decode((string) $attrs, true));
    }

    public function testJumpConfirmedBySecondPacketIsAccepted(): void
    {
        $h = ['accept' => 'application/json'];
        $this->ingest(['id' => 'sim-01', 'lat' => '-6.9218', 'lon' => '107.607', 'timestamp' => $this->ts()], [], $h);
        $this->clock->advance('+2 seconds');
        $first = $this->ingest(['id' => 'sim-01', 'lat' => '-6.8430', 'lon' => '107.476', 'timestamp' => $this->ts()], [], $h);
        self::assertSame('outlier', $first->jsonBody()['status']);
        $this->clock->advance('+2 seconds');
        $second = $this->ingest(['id' => 'sim-01', 'lat' => '-6.8431', 'lon' => '107.4762', 'timestamp' => $this->ts()], [], $h);
        self::assertSame('stored', $second->jsonBody()['status']);
        self::assertSame('-6.843100', (string) $this->live()['lat']);
    }

    public function testStoppedWithIgnitionOnStaysMoving(): void
    {
        $this->ingest(['id' => 'sim-01', 'lat' => '-6.9218', 'lon' => '107.607', 'speed' => '0', 'ignition' => 'true']);
        self::assertSame('bergerak', $this->live()['live_state']);
        $this->clock->advance('+2 seconds');
        $this->ingest(['id' => 'sim-01', 'lat' => '-6.9218', 'lon' => '107.607', 'speed' => '0', 'ignition' => 'false', 'timestamp' => $this->ts()]);
        self::assertSame('parkir', $this->live()['live_state']);
    }

    public function testStalePacketDoesNotRewindLive(): void
    {
        $h = ['accept' => 'application/json'];
        $this->ingest(['id' => 'sim-01', 'lat' => '-6.9218', 'lon' => '107.607', 'timestamp' => $this->ts()], [], $h);
        $this->clock->advance('+2 seconds');
        $res = $this->ingest(['id' => 'sim-01', 'lat' => '-6.9220', 'lon' => '107.607', 'timestamp' => $this->ts(60)], [], $h);
        self::assertSame('stale', $res->jsonBody()['status']);
        self::assertSame('-6.921800', (string) $this->live()['lat']);
    }

    public function testIngestNeedsNoSessionOrCsrf(): void
    {
        $res = $this->ingest([], ['id' => 'sim-01', 'lat' => '-6.9', 'lon' => '107.6'], [], 'POST');
        self::assertSame(200, $res->status);
    }

    public function testBrowserVisitShowsSetupHelpInsteadOfJsonError(): void
    {
        $html = ['accept' => 'text/html,application/xhtml+xml'];
        $res = $this->ingest(['id' => 'mg-abc<script>', 'interval' => '30', 'accuracy' => 'high'], [], $html);

        self::assertSame(200, $res->status);
        self::assertStringContainsString('Traccar Client', $res->body);
        self::assertStringContainsString('mg-abc', $res->body);
        self::assertStringNotContainsString('<script>', $res->body);
        self::assertSame(0, (int) self::pdo()->query('SELECT COUNT(*) FROM positions')->fetchColumn());

        // Klien tanpa Accept HTML tetap mendapat 400 seperti biasa.
        self::assertSame(400, $this->ingest(['id' => 'sim-01'])->status);
    }
}
