<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Integration;

use MotoGuard\Sim\RouteLoader;
use MotoGuard\Sim\Simulator;
use MotoGuard\Sim\Transport;
use Random\Engine\Mt19937;
use Random\Randomizer;

final class SimulatorTest extends DbTestCase
{
    private FakeTransport $http;

    protected function setUp(): void
    {
        parent::setUp();
        $db = self::pdo();
        $db->exec("INSERT INTO units (id, code, plate, model, daily_rate, status) VALUES
            (1, 'MTR-001', 'D 1 A', 'X', 1, 'disewa'), (2, 'MTR-002', 'D 2 B', 'X', 1, 'tersedia')");
        $db->exec("INSERT INTO devices (id, unit_id, kind) VALUES ('sim-01', 1, 'sim'), ('sim-02', 2, 'sim')");
        $db->exec("INSERT INTO renters (id, code, name, nik_hmac, nik_masked, phone_hmac, phone_masked, gender, birth_date)
            VALUES (1, 'PNY-001', 'Uji', 'h', 'm', 'h', 'm', 'L', '1990-01-01')");
        $db->exec("INSERT INTO rentals (code, unit_id, renter_id, start_at, end_at, status, daily_rate)
            VALUES ('TRX-1', 1, 1, '2026-12-09 00:00:00', '2026-12-10 00:00:00', 'aktif', 1)");
        $this->http = new FakeTransport();
    }

    private function sim(): Simulator
    {
        return new Simulator(
            self::pdo(),
            RouteLoader::load(dirname(__DIR__, 2) . '/data/geo/routes'),
            $this->http,
            $this->clock,
            new Randomizer(new Mt19937(3)),
            'http://app/ingest/osmand',
        );
    }

    public function testRentedBikeMovesParkedBikeHeartbeats(): void
    {
        $sim = $this->sim();
        for ($i = 0; $i < 60; ++$i) {
            $this->clock->advance('+1 second');
            $sim->step(1.0);
        }
        $by = array_count_values(array_map(static fn(array $c): string => $c['params']['id'], $this->http->calls));
        self::assertGreaterThanOrEqual(25, $by['sim-01']); // tiap 2 dtk
        self::assertLessThanOrEqual(3, $by['sim-02']);     // heartbeat 30 dtk
        self::assertSame('park', $sim->bikes()[2]->mode());
        self::assertNotSame('park', $sim->bikes()[1]->mode());
    }

    public function testCommandFromReplyIsExecutedAndAcked(): void
    {
        $sim = $this->sim();
        $sim->step(1.0);
        $this->http->reply = ['ok' => true, 'commands' => [['id' => 9, 'type' => 'engine_cut']]];
        $sim->step(2.0);
        $this->http->reply = ['ok' => true, 'commands' => []];
        self::assertTrue($sim->bikes()[1]->engineCut);
        $ack = array_values(array_filter($this->http->calls, static fn(array $c): bool => $c['method'] === 'POST'));
        self::assertSame('http://app/ingest/commands/9/ack', $ack[0]['url']);
        self::assertSame('sim-01', $ack[0]['params']['device']);
    }

    public function testScenarioPickedUpFromSimControl(): void
    {
        $sim = $this->sim();
        $sim->step(1.0);
        self::pdo()->exec("INSERT INTO sim_control (scenario, unit_id) VALUES ('luar_zona', NULL), ('tidak_ada', NULL)");
        $sim->pollScenarios();
        self::assertSame('luar_zona', $sim->bikes()[1]->scenario);
        $st = self::pdo()->query('SELECT scenario, status FROM sim_control ORDER BY id')->fetchAll(\PDO::FETCH_KEY_PAIR);
        self::assertSame(['luar_zona' => 'running', 'tidak_ada' => 'done'], $st);

        self::pdo()->exec("INSERT INTO sim_control (scenario) VALUES ('reset')");
        $sim->pollScenarios();
        self::assertNull($sim->bikes()[1]->scenario);
        self::assertSame(0, (int) self::pdo()->query("SELECT COUNT(*) FROM sim_control WHERE status <> 'done'")->fetchColumn());
    }
}

final class FakeTransport implements Transport
{
    /** @var list<array{url: string, params: array<string, string>, method: string}> */
    public array $calls = [];

    /** @var array<string, mixed> */
    public array $reply = ['ok' => true, 'commands' => []];

    /** @return array<string, mixed> */
    public function send(string $url, array $params, string $method = 'GET'): array
    {
        $this->calls[] = ['url' => $url, 'params' => $params, 'method' => $method];

        return $this->reply;
    }
}
