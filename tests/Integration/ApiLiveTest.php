<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Integration;

use MotoGuard\Http\Request;
use MotoGuard\Support\Seeder;

final class ApiLiveTest extends DbTestCase
{
    public function testRequiresSession(): void
    {
        $res = $this->request('GET', '/api/live');
        self::assertSame(401, $res->status);
        self::assertSame('UNAUTHORIZED', $res->jsonBody()['error']['code']);
    }

    /** @return array<string, mixed> */
    private function live(int $since = 0): array
    {
        $this->session->set('user_id', 1);

        return $this->app()->kernel()->handle(new Request('GET', '/api/live', ['since' => (string) $since]))->jsonBody();
    }

    private function ping(string $device, string $lat): void
    {
        $this->app()->kernel()->handle(new Request('GET', '/ingest/osmand', [
            'id' => $device, 'lat' => $lat, 'lon' => '107.61', 'speed' => '15',
            'timestamp' => (string) $this->clock->now()->getTimestamp(),
        ]));
    }

    public function testFullThenOnlyChangedUnits(): void
    {
        (new Seeder(self::pdo(), str_repeat('ab', 32), $this->clock))->run('sandi-demo-uji');
        // unit_live hasil seed bertanggal lama
        self::pdo()->exec("UPDATE unit_live SET updated_at = '2026-01-01 00:00:00'");

        $first = $this->live();
        self::assertTrue($first['full']);
        self::assertCount(8, $first['units']);
        self::assertSame('D 4521 ABC', $first['units'][0]['plate']);
        self::assertSame('Dadang Suherman', $first['units'][0]['renter_name']);
        self::assertSame((int) $this->clock->now()->format('Uv'), $first['now']);

        $this->clock->advance('+5 seconds');
        self::assertSame([], $this->live($first['now'])['units'], 'tidak ada perubahan');

        $this->ping('sim-03', '-6.9');
        $this->clock->advance('+1 second');
        $delta = $this->live($first['now']);
        self::assertFalse($delta['full']);
        self::assertSame(['MTR-003'], array_column($delta['units'], 'code'));
        self::assertSame('bergerak', $delta['units'][0]['live_state']);
        self::assertSame(-6.9, $delta['units'][0]['lat']);

        // Jauh setelahnya: perubahan lama tidak dikirim ulang.
        $this->clock->advance('+10 seconds');
        self::assertSame([], $this->live((int) $this->clock->now()->format('Uv') - 1000)['units']);
    }

    public function testNewAlertsSinceIncluded(): void
    {
        (new Seeder(self::pdo(), str_repeat('ab', 32), $this->clock))->run('sandi-demo-uji');
        $t0 = (int) $this->clock->now()->format('Uv');
        self::pdo()->prepare("INSERT INTO alerts (unit_id, type, severity, message, created_at) VALUES (1, 'overspeed', 'peringatan', 'uji', ?)")
            ->execute([$this->clock->now()->modify('+3 seconds')->format('Y-m-d H:i:s.v')]);
        $this->clock->advance('+4 seconds');
        $alerts = $this->live($t0)['alerts'];
        self::assertCount(1, $alerts);
        self::assertSame('D 4521 ABC', $alerts[0]['plate']);
    }
}
