<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Integration;

final class AvailabilityApiTest extends DbTestCase
{
    public function testApiExcludesBookedAndMaintenance(): void
    {
        $this->login();
        $this->unit(1);
        $this->unit(2);
        $this->unit(3, 'perawatan');
        self::pdo()->exec("INSERT INTO renters (id, code, name, nik_hmac, nik_masked, phone_hmac, phone_masked, gender, birth_date) VALUES (1, 'PNY-001', 'Dadang', 'h', 'm', 'h', 'm', 'L', '1990-01-01')");
        // 10/12 08:00–11/12 08:00 WIB = 01:00Z
        self::pdo()->exec("INSERT INTO rentals (code, unit_id, renter_id, start_at, end_at, status, daily_rate) VALUES
            ('TRX-1', 1, 1, '2026-12-10 01:00', '2026-12-11 01:00', 'dipesan', 1), ('TRX-2', 2, 1, '2026-12-10 01:00', '2026-12-11 01:00', 'batal', 1)");

        [$st, $body] = $this->api('GET', '/api/availability?start=2026-12-10T12:00&end=2026-12-10T18:00');
        self::assertSame(200, $st);
        $by = array_column($body['units'], null, 'id');
        self::assertSame('bentrok', $by[1]['reason']);
        self::assertSame('TRX-1', $by[1]['conflicts'][0]['code']);
        self::assertTrue($by[2]['available'], 'batal tidak dihitung');
        self::assertSame('perawatan', $by[3]['reason']);
        self::assertSame(1, $body['available']);

        // Tepat bersambung.
        [, $body] = $this->api('GET', '/api/availability?start=2026-12-11T08:00&end=2026-12-12T08:00');
        self::assertTrue(array_column($body['units'], null, 'id')[1]['available']);

        self::assertSame(422, $this->api('GET', '/api/availability?start=2026-12-11T08:00&end=2026-12-11T07:00')[0]);
        self::assertSame(200, $this->request('GET', '/ketersediaan')->status);
    }
}
