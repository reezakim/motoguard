<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Integration;

use MotoGuard\Http\Request;

final class DashboardTest extends DbTestCase
{
    /** @param array<string, string> $query */
    private function home(array $query = []): string
    {
        $res = $this->app()->kernel()->handle(new Request('GET', '/', $query, [], []));
        self::assertSame(200, $res->status);

        return $res->body;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->login();
        $now = $this->clock->now();
        $future = $now->modify('+5 hours 20 minutes')->format('Y-m-d H:i:s');
        $past = $now->modify('-2 hours -10 minutes')->format('Y-m-d H:i:s');
        $this->unit(1, 'disewa');
        $this->unit(2, 'disewa');
        $this->unit(3, 'tersedia');
        $pdo = self::pdo();
        $pdo->exec("UPDATE units SET photo_path = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa' WHERE id = 1");
        $pdo->exec("INSERT INTO renters (id, code, name, nik_hmac, nik_masked, phone_hmac, phone_masked, gender, birth_date, verification) VALUES
            (1, 'PNY-001', 'Dadang', 'h1', 'm', 'p1', 'm', 'L', '1990-01-01', 'lolos'),
            (2, 'PNY-002', 'Euis', 'h2', 'm', 'p2', 'm', 'P', '1992-02-02', 'lolos')");
        $pdo->exec("INSERT INTO rentals (id, code, unit_id, renter_id, start_at, end_at, status, daily_rate, base_fee, total) VALUES
            (1, 'TRX-1', 1, 1, '{$past}', '{$future}', 'aktif', 100000, 100000, 100000),
            (2, 'TRX-2', 2, 2, '{$past}', '{$past}', 'aktif', 100000, 100000, 100000)");
        $pdo->exec("INSERT INTO alerts (unit_id, rental_id, type, severity, message, created_at) VALUES
            (1, 1, 'geofence_exit', 'bahaya', 'x', '{$past}'),
            (1, 1, 'phone_battery_low', 'peringatan', 'x', '{$past}'),
            (3, NULL, 'signal_lost', 'peringatan', 'x', '{$past}')");
    }

    public function testActionPanelListsEachProblemKindWithPlate(): void
    {
        $html = $this->home();
        self::assertStringContainsString('Keluar zona: D 1001 AB', $html);
        self::assertStringContainsString('Sinyal hilang: D 1003 AB', $html);
        self::assertStringContainsString('Baterai HP rendah: D 1001 AB', $html);
        self::assertStringContainsString('Telat dikembalikan', $html);
    }

    public function testGenericIncidentItemCountsOnlyAlertsNotListedAbove(): void
    {
        self::assertStringNotContainsString('insiden lain terbuka', $this->home());
        self::pdo()->exec("INSERT INTO alerts (unit_id, type, severity, message, created_at) VALUES (3, 'overspeed', 'peringatan', 'x', '2026-12-09 03:00')");
        self::assertStringContainsString('1 insiden lain terbuka', $this->home());
    }

    public function testNikRefillItemShownForRentersWithoutEncryptedNik(): void
    {
        self::assertStringContainsString('2 penyewa NIK-nya perlu diisi ulang', $this->home());
    }

    public function testCardsShowPhotoRenterNameAndRemainingTime(): void
    {
        $html = $this->home();
        self::assertStringContainsString('/api/units/1/photo?s=thumb&amp;v=aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa', $html);
        self::assertStringNotContainsString('/api/units/3/photo', $html);
        self::assertStringContainsString('Sisa 5 j 20 mnt', $html);
        self::assertStringContainsString('Telat 2 j 10 mnt', $html);
    }

    public function testFilterInUrlWithCounts(): void
    {
        $html = $this->home();
        self::assertMatchesRegularExpression('/data-f="semua">Semua <b>3<\/b>/', $html);
        self::assertMatchesRegularExpression('/data-f="disewa">Disewa <b>2<\/b>/', $html);
        self::assertMatchesRegularExpression('/data-f="tersedia">Tersedia <b>1<\/b>/', $html);
        self::assertMatchesRegularExpression('/data-f="bermasalah">Bermasalah <b>3<\/b>/', $html);

        $tersedia = $this->home(['f' => 'tersedia']);
        self::assertStringContainsString('D 1003 AB', substr($tersedia, (int) strpos($tersedia, 'fleet-cards')));
        self::assertStringNotContainsString('class="plate">D 1001 AB', $tersedia);
        self::assertStringContainsString('aria-current="page" data-f="tersedia"', $tersedia);
    }

    public function testSearchByRenterNameAndInvalidFilterFallsBack(): void
    {
        $html = $this->home(['q' => 'euis']);
        self::assertStringContainsString('class="plate">D 1002 AB', $html);
        self::assertStringNotContainsString('class="plate">D 1001 AB', $html);
        self::assertStringContainsString('aria-current="page" data-f="semua"', $this->home(['f' => '<script>']));
        self::assertStringContainsString('Tidak ada motor yang cocok', $this->home(['q' => 'zzz']));
    }
}
