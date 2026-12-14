<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Integration;

use MotoGuard\Http\Request;

final class EngineTest extends DbTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        putenv('APP_ENV=dev');
        putenv('LEGACY_GPS_DEMO=true');
        $this->login();
        $this->unit(1, 'disewa');
    }

    protected function tearDown(): void
    {
        putenv('APP_ENV');
        putenv('LEGACY_GPS_DEMO');
        parent::tearDown();
    }

    /**
     * @param array<string, mixed> $q
     *
     * @return array{0: int, 1: mixed}
     */
    private function device(string $path, array $q): array
    {
        $res = $this->app()->kernel()->handle(new Request(str_contains($path, 'ack') ? 'POST' : 'GET', $path, $q, [], ['accept' => 'application/json']));

        return [$res->status, $res->jsonBody()];
    }

    public function testCutRequiresPlateThenFlowsToDone(): void
    {
        [$st, $b] = $this->api('POST', '/api/units/1/engine', ['action' => 'cut', 'plate' => 'D 1001 AC']);
        self::assertSame(422, $st);
        self::assertStringContainsString('D 1001 AB', $b['error']['fields']['plate']);

        [$st, $b] = $this->api('POST', '/api/units/1/engine', ['action' => 'cut', 'plate' => 'd1001ab']);
        self::assertSame(201, $st);
        $id = $b['command']['id'];
        self::assertSame('pending', $b['command']['status']);
        self::assertSame(200, $this->api('POST', '/api/units/1/engine', ['action' => 'cut', 'plate' => 'D 1001 AB'])[0], 'tekan dua kali → perintah yang sama');

        // Paket berikutnya dari perangkat membawa perintah → sent.
        $ts = $this->clock->now()->getTimestamp() + 5;
        [, $resp] = $this->device('/ingest/osmand', ['id' => 'sim-01', 'lat' => -6.8916, 'lon' => 107.6171, 'timestamp' => $ts]);
        self::assertSame([['id' => $id, 'type' => 'engine_cut']], $resp['commands']);
        self::assertSame('sent', $this->api('GET', "/api/commands/{$id}")[1]['command']['status']);

        // Ack → done, unit mati paksa, alert info tercatat sekali.
        $this->device("/ingest/commands/{$id}/ack", ['device' => 'sim-01', 'ok' => 'true']);
        $this->device("/ingest/commands/{$id}/ack", ['device' => 'sim-01', 'ok' => 'true']);
        self::assertSame('done', $this->api('GET', "/api/commands/{$id}")[1]['command']['status']);
        self::assertSame(['1', 'mesin_mati_paksa'], array_map('strval', array_values(self::pdo()->query('SELECT engine_cut, live_state FROM unit_live')->fetch(\PDO::FETCH_NUM))));
        self::assertSame(1, (int) self::pdo()->query("SELECT COUNT(*) FROM alerts WHERE type = 'engine_cut'")->fetchColumn());

        // Paket berikutnya tidak menghapus status mati paksa.
        $this->device('/ingest/osmand', ['id' => 'sim-01', 'lat' => -6.8916, 'lon' => 107.6171, 'timestamp' => $ts + 5, 'speed' => 0]);
        self::assertSame('mesin_mati_paksa', self::pdo()->query('SELECT live_state FROM unit_live')->fetchColumn());

        // Hidupkan lagi (tanpa ketik plat).
        [$st, $b] = $this->api('POST', '/api/units/1/engine', ['action' => 'restore']);
        self::assertSame(201, $st);
        $this->device("/ingest/commands/{$b['command']['id']}/ack", ['device' => 'sim-01']);
        self::assertSame('0', (string) self::pdo()->query('SELECT engine_cut FROM unit_live')->fetchColumn());
    }

    public function testFailedAckAndNoDevice(): void
    {
        [, $b] = $this->api('POST', '/api/units/1/engine', ['action' => 'cut', 'plate' => 'D 1001 AB']);
        $this->device("/ingest/commands/{$b['command']['id']}/ack", ['device' => 'sim-01', 'ok' => 'false']);
        self::assertSame('failed', $this->api('GET', "/api/commands/{$b['command']['id']}")[1]['command']['status']);
        self::assertSame('0', (string) self::pdo()->query('SELECT engine_cut FROM unit_live')->fetchColumn());

        self::pdo()->exec('UPDATE devices SET unit_id = NULL');
        self::assertSame(409, $this->api('POST', '/api/units/1/engine', ['action' => 'cut', 'plate' => 'D 1001 AB'])[0]);
    }
}
