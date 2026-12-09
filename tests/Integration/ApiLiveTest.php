<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Integration;

use MotoGuard\Support\Seeder;

final class ApiLiveTest extends DbTestCase
{
    public function testRequiresSession(): void
    {
        $res = $this->request('GET', '/api/live');
        self::assertSame(401, $res->status);
        self::assertSame('UNAUTHORIZED', $res->jsonBody()['error']['code']);
    }

    public function testReturnsUnitsWithRental(): void
    {
        (new Seeder(self::pdo(), str_repeat('ab', 32), $this->clock))->run('sandi-demo-uji');
        $this->session->set('user_id', 1);
        $res = $this->request('GET', '/api/live', [], [], '10.0.0.1');
        self::assertSame(200, $res->status);
        $data = $res->jsonBody();
        self::assertSame((int) $this->clock->now()->format('Uv'), $data['now']);
        self::assertCount(8, $data['units']);
        self::assertSame('D 4521 ABC', $data['units'][0]['plate']);
        self::assertSame('Dadang Suherman', $data['units'][0]['renter_name']);
        self::assertIsFloat($data['units'][0]['lat']);
        self::assertSame([], $data['alerts']);
    }
}
