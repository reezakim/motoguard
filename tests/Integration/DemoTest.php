<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Integration;

final class DemoTest extends DbTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        putenv('APP_ENV=dev');
        putenv('DEMO_MODE=true');
        $this->login();
        $this->unit(1, 'disewa');
        $this->unit(2, 'disewa');
        $this->unit(3, 'tersedia');
        self::pdo()->exec("INSERT INTO renters (id, code, name, nik_hmac, nik_masked, phone_hmac, phone_masked, gender, birth_date) VALUES (1, 'PNY-001', 'Dadang', 'h', 'm', 'h', 'm', 'L', '1990-01-01')");
        // Waktu uji 2026-12-09 08:00 UTC.
        self::pdo()->exec("INSERT INTO rentals (code, unit_id, renter_id, start_at, end_at, status, daily_rate) VALUES
            ('TRX-1', 1, 1, '2026-12-09 06:00:00', '2026-12-10 06:00:00', 'aktif', 1),
            ('TRX-2', 2, 1, '2026-12-09 06:00:00', '2026-12-10 06:00:00', 'aktif', 1)");
    }

    protected function tearDown(): void
    {
        putenv('APP_ENV');
        putenv('DEMO_MODE');
    }

    public function testDisabledWithoutDemoMode(): void
    {
        putenv('DEMO_MODE=false');
        self::assertSame(404, $this->api('POST', '/api/demo/scenario', ['scenario' => 'ngebut'])[0]);
        self::assertSame(404, $this->api('GET', '/api/demo/status')[0]);
        self::assertSame(404, $this->request('GET', '/demo')->status);
        self::assertSame(0, (int) self::pdo()->query('SELECT COUNT(*) FROM sim_control')->fetchColumn());
    }

    public function testUnknownScenarioIs422(): void
    {
        [$st, $b] = $this->api('POST', '/api/demo/scenario', ['scenario' => 'meledak']);
        self::assertSame(422, $st);
        self::assertArrayHasKey('scenario', $b['error']['fields']);
    }

    public function testAutoPicksRentedUnitAndQueuesForSimulator(): void
    {
        [$st, $b] = $this->api('POST', '/api/demo/scenario', ['scenario' => 'ngebut']);
        self::assertSame(201, $st);
        self::assertSame('Ngebut', $b['expect']);
        self::assertContains($b['unit']['id'], [1, 2]);
        self::assertSame(['ngebut', (string) $b['unit']['id'], 'pending'], array_values(array_map('strval', self::pdo()->query('SELECT scenario, unit_id, status FROM sim_control')->fetch(\PDO::FETCH_NUM))));

        // Unit tidak disewa → 409 dengan alasan.
        [$st, $b] = $this->api('POST', '/api/demo/scenario', ['scenario' => 'luar_zona', 'unit_id' => '3']);
        self::assertSame(409, $st);
        self::assertStringContainsString('disewa', $b['error']['message']);
    }

    public function testLateMovesEndAtIntoPast(): void
    {
        [$st] = $this->api('POST', '/api/demo/scenario', ['scenario' => 'telat', 'unit_id' => '2']);
        self::assertSame(201, $st);
        self::assertSame('2026-12-09 07:58:00.000', self::pdo()->query('SELECT end_at FROM rentals WHERE unit_id = 2')->fetchColumn());
        self::assertSame('2026-12-10 06:00:00.000', self::pdo()->query('SELECT end_at FROM rentals WHERE unit_id = 1')->fetchColumn());
    }

    public function testSignalBackNeedsSilentUnit(): void
    {
        self::assertSame(409, $this->api('POST', '/api/demo/scenario', ['scenario' => 'sinyal_kembali'])[0]);
        self::pdo()->exec("UPDATE unit_live SET live_state = 'sinyal_hilang' WHERE unit_id = 2");
        [$st, $b] = $this->api('POST', '/api/demo/scenario', ['scenario' => 'sinyal_kembali']);
        self::assertSame(201, $st);
        self::assertSame(2, $b['unit']['id']);
        // Unit yang hilang sinyal tidak dipilih otomatis untuk skenario lain.
        self::assertSame(1, $this->api('POST', '/api/demo/scenario', ['scenario' => 'ngebut'])[1]['unit']['id']);
    }

    public function testResetAcksAlertsRestoresEngineAndExtendsLateRental(): void
    {
        self::pdo()->exec("INSERT INTO alerts (unit_id, type, severity, message, created_at) VALUES
            (1, 'overspeed', 'peringatan', 'x', '2026-12-09 07:50:00'), (2, 'engine_cut', 'info', 'y', '2026-12-09 07:51:00')");
        self::pdo()->exec("UPDATE unit_live SET engine_cut = 1, live_state = 'mesin_mati_paksa' WHERE unit_id = 2");
        $this->api('POST', '/api/demo/scenario', ['scenario' => 'telat', 'unit_id' => '1']);

        [$st, $b] = $this->api('POST', '/api/demo/scenario', ['scenario' => 'reset']);
        self::assertSame(201, $st);
        self::assertSame(['alerts' => 2, 'engines' => 1, 'rentals' => 1], $b['reset']);
        self::assertSame(0, (int) self::pdo()->query('SELECT COUNT(*) FROM alerts WHERE ack_at IS NULL')->fetchColumn());
        self::assertSame(2, (int) self::pdo()->query("SELECT COUNT(*) FROM alert_actions WHERE note = 'Reset demo'")->fetchColumn());
        self::assertSame(['sim-02', 'engine_restore'], self::pdo()->query('SELECT device_id, type FROM commands')->fetch(\PDO::FETCH_NUM));
        self::assertSame('2026-12-09 11:00:00.000', self::pdo()->query('SELECT end_at FROM rentals WHERE unit_id = 1')->fetchColumn());
        self::assertSame(1, (int) self::pdo()->query("SELECT COUNT(*) FROM sim_control WHERE scenario = 'reset' AND unit_id IS NULL")->fetchColumn());

        // Reset kedua tidak menggandakan perintah hidupkan.
        self::assertSame(0, $this->api('POST', '/api/demo/scenario', ['scenario' => 'reset'])[1]['reset']['engines']);
    }

    public function testStatusAndPage(): void
    {
        $this->api('POST', '/api/demo/scenario', ['scenario' => 'luar_zona', 'unit_id' => '1']);
        [$st, $b] = $this->api('GET', '/api/demo/status');
        self::assertSame(200, $st);
        self::assertSame('Keluar zona', $b['runs'][0]['label']);
        self::assertSame('D 1001 AB', $b['runs'][0]['plate']);
        self::assertTrue($b['units'][0]['rented']);
        $html = $this->request('GET', '/demo')->body;
        self::assertStringContainsString('data-scenario="curi_cabut_aki"', $html);
        self::assertStringContainsString('Shift+6', $html);
    }
}
