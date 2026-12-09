<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Integration;

final class ArmadaTest extends DbTestCase
{
    /**
     * @param array<string, string> $over
     *
     * @return array<string, string>
     */
    private function form(array $over = []): array
    {
        return $over + ['code' => 'mtr-020', 'plate' => 'd  9001  xy', 'model' => 'Honda Vario 125', 'daily_rate' => '90000', 'status' => 'tersedia', 'device_id' => 'sim-20'];
    }

    public function testCreateNormalizesAndPairsDevice(): void
    {
        $this->login();
        [$st, $body] = $this->api('POST', '/api/units', $this->form());
        self::assertSame(201, $st);
        $u = self::pdo()->query("SELECT u.code, u.plate, d.id dev, l.live_state FROM units u JOIN devices d ON d.unit_id = u.id JOIN unit_live l ON l.unit_id = u.id WHERE u.id = {$body['id']}")->fetch();
        self::assertSame(['code' => 'MTR-020', 'plate' => 'D 9001 XY', 'dev' => 'sim-20', 'live_state' => 'parkir'], $u);
    }

    public function testDuplicateCodeRejectedOnField(): void
    {
        $this->login();
        $this->unit(1);
        [$st, $body] = $this->api('POST', '/api/units', $this->form(['code' => 'MTR-001']));
        self::assertSame(422, $st);
        self::assertSame('Kode MTR-001 sudah dipakai unit lain.', $body['error']['fields']['code']);
    }

    public function testInvalidFieldsReported(): void
    {
        $this->login();
        [$st, $body] = $this->api('POST', '/api/units', ['code' => '!', 'plate' => '1234', 'model' => '', 'daily_rate' => 'abc']);
        self::assertSame(422, $st);
        self::assertEqualsCanonicalizing(['code', 'plate', 'model', 'daily_rate'], array_keys($body['error']['fields']));
    }

    public function testDeviceAlreadyOnOtherUnitRejected(): void
    {
        $this->login();
        $this->unit(1);
        [$st, $body] = $this->api('POST', '/api/units', $this->form(['device_id' => 'sim-01']));
        self::assertSame(422, $st);
        self::assertArrayHasKey('device_id', $body['error']['fields']);
    }

    public function testUpdateKeepsRentedStatusAndCanUnpair(): void
    {
        $this->login();
        $this->unit(1, 'disewa');
        [$st] = $this->api('PUT', '/api/units/1', $this->form(['code' => 'MTR-001', 'plate' => 'D 1001 AB', 'status' => 'tersedia', 'device_id' => '']));
        self::assertSame(200, $st);
        self::assertSame('disewa', self::pdo()->query('SELECT status FROM units WHERE id = 1')->fetchColumn());
        self::assertNull(self::pdo()->query("SELECT unit_id FROM devices WHERE id = 'sim-01'")->fetchColumn());
    }

    public function testDeleteWithoutHistoryRemovesElseDeactivates(): void
    {
        $this->login();
        $this->unit(1);
        $this->unit(2);
        self::pdo()->exec("INSERT INTO renters (id, code, name, nik_hmac, nik_masked, phone_hmac, phone_masked, gender, birth_date) VALUES (1, 'PNY-001', 'A', 'h', 'm', 'h', 'm', 'L', '1990-01-01')");
        self::pdo()->exec("INSERT INTO rentals (code, unit_id, renter_id, start_at, end_at, status, daily_rate) VALUES ('TRX-1', 2, 1, '2026-12-01', '2026-12-02', 'selesai', 1)");
        self::assertSame('hapus', $this->api('DELETE', '/api/units/1')[1]['action']);
        self::assertSame('nonaktif', $this->api('POST', '/api/units/2/delete')[1]['action']);
        self::assertSame('nonaktif', self::pdo()->query('SELECT status FROM units WHERE id = 2')->fetchColumn());
    }

    public function testPageRenders(): void
    {
        $this->login();
        $this->unit(1);
        $res = $this->request('GET', '/armada');
        self::assertSame(200, $res->status);
        self::assertStringContainsString('D 1001 AB', $res->body);
    }
}
