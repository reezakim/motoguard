<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Integration;

use MotoGuard\Http\Request;
use MotoGuard\Http\Response;
use MotoGuard\Repo\CommandRepo;

final class CommandQueueTest extends DbTestCase
{
    private const JSON = ['accept' => 'application/json'];

    protected function setUp(): void
    {
        parent::setUp();
        putenv('APP_ENV=dev');
        putenv('LEGACY_GPS_DEMO=true');
        $db = self::pdo();
        $db->exec("INSERT INTO units (id, code, plate, model, daily_rate) VALUES (1, 'MTR-001', 'D 4521 ABC', 'Honda Vario 160', 100000)");
        $db->exec("INSERT INTO devices (id, unit_id, kind) VALUES ('sim-01', 1, 'sim'), ('sim-02', NULL, 'sim')");
    }

    protected function tearDown(): void
    {
        putenv('APP_ENV');
        putenv('LEGACY_GPS_DEMO');
        parent::tearDown();
    }

    /** @param array<string, string> $headers */
    private function ping(string $device = 'sim-01', array $headers = self::JSON): Response
    {
        $this->clock->advance('+2 seconds');

        return $this->app()->kernel()->handle(new Request('GET', '/ingest/osmand', [
            'id' => $device, 'lat' => '-6.9', 'lon' => '107.6', 'timestamp' => (string) $this->clock->now()->getTimestamp(),
        ], [], $headers));
    }

    /** @param array<string, string> $body */
    private function ack(int $id, array $body): Response
    {
        return $this->app()->kernel()->handle(new Request('POST', "/ingest/commands/{$id}/ack", [], $body));
    }

    private function cmdStatus(int $id): string
    {
        return (string) self::pdo()->query("SELECT status FROM commands WHERE id = {$id}")->fetchColumn();
    }

    public function testPendingCommandDeliveredOnceThenAcked(): void
    {
        $id = (new CommandRepo(self::pdo()))->enqueue('sim-01', 'engine_cut', null);

        self::assertSame([['id' => $id, 'type' => 'engine_cut']], $this->ping()->jsonBody()['commands']);
        self::assertSame('sent', $this->cmdStatus($id));
        self::assertSame([], $this->ping()->jsonBody()['commands'], 'tidak dikirim dua kali sebelum batas kirim ulang');

        $res = $this->ack($id, ['device' => 'sim-01']);
        self::assertSame(200, $res->status);
        self::assertSame('done', $res->jsonBody()['command']['status']);
        self::assertSame('done', $this->cmdStatus($id));
        self::assertNotNull(self::pdo()->query("SELECT done_at FROM commands WHERE id = {$id}")->fetchColumn());
    }

    public function testUnackedCommandResentAfter30Seconds(): void
    {
        $id = (new CommandRepo(self::pdo()))->enqueue('sim-01', 'engine_restore', null);
        $this->ping();
        $this->clock->advance('+31 seconds');
        self::assertSame([['id' => $id, 'type' => 'engine_restore']], $this->ping()->jsonBody()['commands']);
    }

    public function testTextClientDoesNotConsumeCommands(): void
    {
        $id = (new CommandRepo(self::pdo()))->enqueue('sim-01', 'engine_cut', null);
        self::assertSame('OK', $this->ping('sim-01', [])->body);
        self::assertSame('pending', $this->cmdStatus($id));
    }

    public function testCommandsAreScopedPerDevice(): void
    {
        (new CommandRepo(self::pdo()))->enqueue('sim-01', 'engine_cut', null);
        self::assertSame([], $this->ping('sim-02')->jsonBody()['commands']);
    }

    public function testAckByOtherDeviceRejected(): void
    {
        $id = (new CommandRepo(self::pdo()))->enqueue('sim-01', 'engine_cut', null);
        self::assertSame(404, $this->ack($id, ['device' => 'sim-02'])->status);
        self::assertSame(404, $this->ack($id, ['device' => 'hantu'])->status);
        self::assertSame(404, $this->ack($id, [])->status);
        self::assertSame('pending', $this->cmdStatus($id));
    }

    public function testAckFailed(): void
    {
        $id = (new CommandRepo(self::pdo()))->enqueue('sim-01', 'engine_cut', null);
        self::assertSame('failed', $this->ack($id, ['device' => 'sim-01', 'ok' => 'false'])->jsonBody()['command']['status']);
    }
}
