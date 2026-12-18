<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Integration;

use MotoGuard\Http\Request;
use MotoGuard\Http\Response;

/** S9: HP penyewa dilacak lewat Traccar Client selama masa sewa saja. */
final class PhoneTrackingTest extends DbTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        putenv('APP_ENV=prod');
        putenv('GPS_TRACKING=true');
        putenv('APP_URL=https://rental.contoh.test');
        $this->login('admin');
        self::pdo()->exec("INSERT INTO units (id, code, plate, model, daily_rate, status) VALUES (1, 'MTR-001', 'D 1001 AB', 'Honda Uji', 100000, 'tersedia')");
        self::pdo()->exec("INSERT INTO renters (id, code, name, nik_hmac, nik_masked, phone_hmac, phone_masked, gender, birth_date, verification) VALUES
            (1, 'PNY-001', 'Dadang', 'h', 'm', 'h', 'm', 'L', '1990-01-01', 'lolos')");
    }

    protected function tearDown(): void
    {
        putenv('APP_ENV');
        putenv('GPS_TRACKING');
        putenv('APP_URL');
        putenv('DEMO_SIM');
        parent::tearDown();
    }

    /** @return int id sewa aktif */
    private function rent(bool $track = true): int
    {
        [$st, $b] = $this->api('POST', '/api/rentals', [
            'renter_id' => 1, 'unit_id' => 1, 'activate' => true, 'track' => $track,
            'start' => '2026-12-09T15:00', 'end' => '2026-12-10T15:00', 'payment' => 'lunas',
        ]);
        self::assertSame(201, $st, (string) json_encode($b));

        return (int) $b['id'];
    }

    private function phoneId(): string
    {
        return (string) self::pdo()->query("SELECT id FROM devices WHERE kind = 'phone' ORDER BY created_at DESC LIMIT 1")->fetchColumn();
    }

    /** @param array<string, string> $extra */
    private function ping(string $device, array $extra = [], float $lat = -6.9, float $lng = 107.6): Response
    {
        $this->clock->advance('+2 seconds');

        return $this->app()->kernel()->handle(new Request('GET', '/ingest/osmand', $extra + [
            'id' => $device, 'lat' => (string) $lat, 'lon' => (string) $lng, 'timestamp' => (string) $this->clock->now()->getTimestamp(),
        ], [], ['accept' => 'application/json'], [], '10.0.0.9'));
    }

    private function scalar(string $sql): int
    {
        return (int) self::pdo()->query($sql)->fetchColumn();
    }

    public function testActivationWithTrackingCreatesUnguessablePhoneDevice(): void
    {
        $rental = $this->rent();
        $d = self::pdo()->query("SELECT * FROM devices WHERE kind = 'phone'")->fetch();
        self::assertMatchesRegularExpression('/^mg-[a-z2-7]{20}$/', (string) $d['id']);
        self::assertSame(1, (int) $d['unit_id']);
        self::assertSame($rental, (int) $d['rental_id']);
        self::assertNull($d['revoked_at']);
        self::assertSame(200, $this->ping((string) $d['id'])->status);
        self::assertSame(1, $this->scalar('SELECT COUNT(*) FROM positions'));
    }

    public function testPointsRecordedBeforePhoneWasBoundAreDropped(): void
    {
        $this->rent();
        $id = $this->phoneId();
        $before = (string) ($this->clock->now()->getTimestamp() - 600);

        // Antrean lama di HP (10 menit sebelum dipasang): 200 agar dibuang dari antrean, tapi tidak disimpan.
        $res = $this->ping($id, ['timestamp' => $before]);
        self::assertSame(200, $res->status);
        self::assertSame('before_tracking', $res->jsonBody()['status']);
        self::assertSame(0, $this->scalar('SELECT COUNT(*) FROM positions'));

        self::assertSame('stored', $this->ping($id)->jsonBody()['status']);
        self::assertSame(1, $this->scalar('SELECT COUNT(*) FROM positions'));
    }

    public function testActivationWithoutTrackingCreatesNoDevice(): void
    {
        $this->rent(false);
        self::assertSame(0, $this->scalar('SELECT COUNT(*) FROM devices'));
    }

    public function testIngestRejectsAnythingNotBoundToAnActiveRental(): void
    {
        self::pdo()->exec("INSERT INTO devices (id, unit_id, kind) VALUES ('alat-lepas', 1, 'tracker')");
        self::assertSame(404, $this->ping('alat-lepas')->status, 'produksi hanya menerima HP yang terikat sewa aktif');

        $this->rent();
        $id = $this->phoneId();
        self::pdo()->exec("UPDATE devices SET revoked_at = '2026-12-09 08:00:00' WHERE id = '{$id}'");
        $res = $this->ping($id);
        self::assertSame(404, $res->status);
        self::assertSame($this->ping('tidak-ada')->jsonBody(), $res->jsonBody(), 'sama persis dengan perangkat tak dikenal');

        self::pdo()->exec("UPDATE devices SET revoked_at = NULL WHERE id = '{$id}'");
        self::pdo()->exec("UPDATE rentals SET status = 'selesai'");
        self::assertSame(404, $this->ping($id)->status);
        self::assertSame(0, $this->scalar('SELECT COUNT(*) FROM positions'));
    }

    public function testTrackingRequestIsRefusedWhenGpsOff(): void
    {
        putenv('GPS_TRACKING=false');
        [$st, $b] = $this->api('POST', '/api/rentals', [
            'renter_id' => 1, 'unit_id' => 1, 'activate' => true, 'track' => true,
            'start' => '2026-12-09T15:00', 'end' => '2026-12-10T15:00',
        ]);
        self::assertSame(422, $st);
        self::assertArrayHasKey('track', $b['error']['fields']);
        self::assertSame(0, $this->scalar('SELECT COUNT(*) FROM rentals'));
    }

    public function testConsentIsRecordedPerRentalOnlyWhenTracked(): void
    {
        $rental = $this->rent();
        $c = self::pdo()->query('SELECT * FROM consent_records')->fetch();
        self::assertSame('phone_tracking', $c['consent_type']);
        self::assertSame($rental, (int) $c['rental_id']);
        self::assertSame(1, (int) $c['recorded_by']);
        self::assertNotSame('', (string) $c['policy_version']);
        self::assertSame(64, strlen((string) $c['purpose_text_hash']));
        self::assertNotNull($c['accepted_at']);

        self::pdo()->exec("UPDATE rentals SET status = 'selesai'");
        self::pdo()->exec("UPDATE units SET status = 'tersedia'");
        $this->rent(false);
        self::assertSame(1, $this->scalar('SELECT COUNT(*) FROM consent_records'));
    }

    public function testRentalDetailShowsPhoneSetupWithQrAndWhatsappLink(): void
    {
        $rental = $this->rent();
        $id = $this->phoneId();
        $html = $this->page('/sewa', ['id' => (string) $rental]);
        self::assertStringContainsString('Pasang di HP penyewa', $html);
        self::assertStringContainsString('https://rental.contoh.test/ingest/osmand', $html);
        self::assertStringContainsString($id, $html);
        self::assertStringContainsString('<svg class="qr"', $html);
        self::assertStringContainsString('https://wa.me/?text=', $html);
        self::assertStringContainsString('bukan motor', $html);
        self::assertStringContainsString('Belum ada posisi masuk', $html);
        self::assertStringNotContainsString('style=', $html, 'CSP memblokir atribut style');

        $this->ping($id);
        self::assertStringContainsString('/replay?unit=1', $this->page('/sewa', ['id' => (string) $rental]));
    }

    public function testMiniMapWithTwoViewsAppearsOnlyOnceAPositionExists(): void
    {
        $rental = $this->rent();
        $before = $this->page('/sewa', ['id' => (string) $rental]);
        self::assertStringNotContainsString('data-minimap', $before);

        $this->ping($this->phoneId());
        $html = $this->page('/sewa', ['id' => (string) $rental]);
        self::assertStringContainsString('data-minimap', $html);
        self::assertStringContainsString('Posisi terakhir', $html);
        self::assertStringContainsString('Rute hari ini', $html);
        self::assertStringContainsString('vendor/leaflet/leaflet.js', $html);
        self::assertStringContainsString('/js/sewa-map.js', $html);
        self::assertMatchesRegularExpression('/data-mins="\d+"/', $html);
    }

    public function testTrackingCheckboxOnlyWhenGpsOn(): void
    {
        self::assertStringContainsString('name="track"', $this->page('/sewa', ['baru' => '1']));
        putenv('GPS_TRACKING=false');
        self::assertStringNotContainsString('name="track"', $this->page('/sewa', ['baru' => '1']));
    }

    /** @param array<string, string> $query */
    private function page(string $path, array $query = []): string
    {
        $res = $this->app()->kernel()->handle(new Request('GET', $path, $query));
        self::assertSame(200, $res->status);

        return $res->body;
    }

    public function testReturnRevokesPhoneAndRejectsFurtherPackets(): void
    {
        $rental = $this->rent();
        $id = $this->phoneId();
        $this->ping($id);
        [$st] = $this->api('POST', "/api/rentals/{$rental}/return", ['payment' => 'lunas', 'return_condition' => 'baik']);
        self::assertSame(200, $st);

        $d = self::pdo()->query("SELECT unit_id, revoked_at FROM devices WHERE id = '{$id}'")->fetch();
        self::assertNull($d['unit_id']);
        self::assertNotNull($d['revoked_at']);
        self::assertSame(404, $this->ping($id)->status);
        self::assertSame(1, $this->scalar('SELECT COUNT(*) FROM positions'));
        self::assertSame(0, $this->scalar('SELECT COUNT(*) FROM unit_live'), 'posisi penyewa tidak menempel di unit');

        $html = $this->page('/sewa', ['id' => (string) $rental]);
        self::assertStringContainsString('Pelacakan dihentikan', $html);
        self::assertStringContainsString('menghapus aplikasi', $html);
        self::assertStringNotContainsString($id, $html);
    }

    /** @return list<string> */
    private function alertTypes(): array
    {
        return self::pdo()->query('SELECT type FROM alerts ORDER BY id')->fetchAll(\PDO::FETCH_COLUMN);
    }

    public function testLowPhoneBatteryAlertsOncePerDrop(): void
    {
        $this->rent();
        $id = $this->phoneId();
        $this->ping($id, ['batt' => '40']);
        $this->ping($id, ['batt' => '14']);
        $this->ping($id, ['batt' => '12']);
        self::assertSame(['phone_battery_low'], $this->alertTypes());
        self::assertStringContainsString('HP penyewa', (string) self::pdo()->query('SELECT message FROM alerts')->fetchColumn());
        $this->ping($id, ['batt' => '10', 'charge' => 'true']);
        $this->ping($id, ['batt' => '60', 'charge' => 'true']);
        $this->ping($id, ['batt' => '9']);
        self::assertSame(['phone_battery_low', 'phone_battery_low'], $this->alertTypes());
    }

    public function testChargingPhoneDoesNotAlert(): void
    {
        $this->rent();
        $this->ping($this->phoneId(), ['batt' => '8', 'charge' => 'true']);
        self::assertSame([], $this->alertTypes());
    }

    public function testTrackedRentalGetsDefaultZoneSoGeofenceWorks(): void
    {
        $poly = '{"type":"Polygon","coordinates":[[[107.5,-7.0],[107.7,-7.0],[107.7,-6.8],[107.5,-6.8],[107.5,-7.0]]]}';
        self::pdo()->exec("INSERT INTO zones (id, name, kind, polygon, is_default) VALUES (7, 'Bandung', 'izin', '{$poly}', 1)");
        \MotoGuard\Rules\PacketRules::forgetZones();
        $rental = $this->rent();
        self::assertSame(7, $this->scalar("SELECT zone_id FROM rentals WHERE id = {$rental}"));
        $id = $this->phoneId();
        $this->ping($id);
        $this->clock->advance('+30 minutes');
        $this->ping($id, [], -6.9, 107.9);
        self::assertContains('geofence_exit', $this->alertTypes());
    }

    public function testWorkerSignalLostOnlyAfterPhoneWentQuiet(): void
    {
        $this->rent();
        $worker = fn(): array => (new \MotoGuard\Worker\Worker(self::pdo(), $this->clock, 600, 3600, true))->tick();
        $this->clock->advance('+20 minutes');
        self::assertSame(0, $worker()['signal_lost'], 'HP belum pernah mengirim apa pun');
        $this->ping($this->phoneId());
        $this->clock->advance('+9 minutes');
        self::assertSame(0, $worker()['signal_lost']);
        $this->clock->advance('+2 minutes');
        self::assertSame(1, $worker()['signal_lost']);
        self::assertStringContainsString('HP penyewa', (string) self::pdo()->query("SELECT message FROM alerts WHERE type = 'signal_lost'")->fetchColumn());
    }

    public function testRepeatedSignalLossKeepsOneAlertPerRental(): void
    {
        $this->rent();
        $id = $this->phoneId();
        $worker = fn(): array => (new \MotoGuard\Worker\Worker(self::pdo(), $this->clock, 600, 3600, true))->tick();
        for ($i = 0; $i < 3; ++$i) {
            $this->ping($id);
            $this->clock->advance('+11 minutes');
            self::assertSame(1, $worker()['signal_lost']);
        }
        $this->ping($id);

        self::assertSame(1, $this->scalar("SELECT COUNT(*) FROM alerts WHERE type IN ('signal_lost', 'signal_back')"));
        $a = self::pdo()->query("SELECT message, ack_at FROM alerts WHERE type = 'signal_lost'")->fetch();
        self::assertStringContainsString('Sudah 3× selama sewa ini.', (string) $a['message']);
        self::assertNotNull($a['ack_at'], 'sinyal kembali menutup alert');
        self::assertSame(2, $this->scalar("SELECT COUNT(*) FROM alert_actions WHERE action = 'dibuka_lagi'"));
        self::assertSame(3, $this->scalar("SELECT COUNT(*) FROM alert_actions WHERE action = 'sinyal_kembali'"));
    }

    public function testLocationMapShowsLastPhonePositionOnlyWhileTracked(): void
    {
        $rental = $this->rent();
        $this->ping($this->phoneId(), ['batt' => '64'], -6.91, 107.61);

        [$st, $body] = $this->api('GET', '/api/admin/locations?type=phone');
        self::assertSame(200, $st);
        self::assertCount(1, $body['phones']);
        $h = $body['phones'][0];
        self::assertSame([$rental, -6.91, 107.61, 64], [$h['rental_id'], $h['lat'], $h['lng'], $h['battery']]);
        self::assertSame([], $body['points'], 'filter HP saja');
        self::assertSame([], $this->api('GET', '/api/admin/locations?status=menunggu')[1]['phones']);

        self::pdo()->exec("UPDATE devices SET revoked_at = '2026-12-09 09:00:00'");
        self::assertSame([], $this->api('GET', '/api/admin/locations')[1]['phones'], 'pelacakan berhenti → hilang dari peta');
    }

    public function testWorkerStillFlagsOverdueForUntrackedRentalWhenGpsOn(): void
    {
        $this->rent(false);
        $this->clock->advance('+3 days');
        $res = (new \MotoGuard\Worker\Worker(self::pdo(), $this->clock, 600, 3600, true))->tick();
        self::assertSame(1, $res['overdue']);
        self::assertSame(0, $res['signal_lost']);
    }

    public function testPhonePositionsAreDeletedThirtyDaysAfterTheRentalEnds(): void
    {
        $rental = $this->rent();
        $id = $this->phoneId();
        $this->ping($id);
        $this->ping($id);
        $worker = fn(): array => (new \MotoGuard\Worker\Worker(self::pdo(), $this->clock, 600, 3600, false))->tick();

        self::pdo()->exec('UPDATE positions SET recorded_at = recorded_at - INTERVAL 40 DAY');
        self::assertSame(0, $worker()['pruned_phone'], 'sewa belum selesai');
        self::assertSame(2, $this->scalar('SELECT COUNT(*) FROM positions'), 'prune umum tidak menyentuh posisi HP');

        [$st] = $this->api('POST', "/api/rentals/{$rental}/return", ['payment' => 'lunas', 'return_condition' => 'baik']);
        self::assertSame(200, $st);
        $this->clock->advance('+29 days');
        self::assertSame(0, $worker()['pruned_phone']);
        $this->clock->advance('+2 days');
        self::assertSame(2, $worker()['pruned_phone']);
        self::assertSame(0, $this->scalar('SELECT COUNT(*) FROM positions'));
    }

    public function testTrackShowsOnlyTheCurrentRentersPhone(): void
    {
        $first = $this->rent();
        $this->ping($this->phoneId());
        $this->api('POST', "/api/rentals/{$first}/return", ['payment' => 'lunas', 'return_condition' => 'baik']);
        $points = fn(): int => count($this->api('GET', '/api/units/1/track?mins=60')[1]['points']);
        self::assertSame(1, $points(), 'riwayat sewa selesai tetap bisa dilihat');

        $this->clock->advance('+2 seconds');
        $this->rent();
        $active = (string) self::pdo()->query("SELECT id FROM devices WHERE kind = 'phone' AND revoked_at IS NULL")->fetchColumn();
        self::assertSame(0, $points(), 'jejak penyewa sebelumnya tidak tercampur');
        $this->ping($active, [], -6.91, 107.61);
        self::assertSame(1, $points());
    }
}
