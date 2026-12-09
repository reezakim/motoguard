<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Integration;

use MotoGuard\Support\Seeder;

final class SeedTest extends DbTestCase
{
    private const KEY = '00112233445566778899aabbccddeeff00112233445566778899aabbccddeeff';

    /** @return array<string, int> */
    private function counts(): array
    {
        $out = [];
        foreach (['users', 'zones', 'units', 'devices', 'renters', 'rentals', 'unit_live'] as $t) {
            $out[$t] = (int) self::pdo()->query("SELECT COUNT(*) FROM {$t}")->fetchColumn();
        }

        return $out;
    }

    public function testSeedTwiceNoDuplicates(): void
    {
        $seeder = new Seeder(self::pdo(), self::KEY, $this->clock);
        $seeder->run('sandi-demo-uji');
        $first = $this->counts();
        $again = $seeder->run('sandi-demo-uji');
        self::assertSame($first, $this->counts());
        self::assertSame(0, array_sum($again));

        self::assertSame(['users' => 1, 'zones' => 1, 'units' => 8, 'devices' => 8, 'renters' => 6, 'rentals' => 25, 'unit_live' => 8], $first);
        $q = static fn(string $sql): int => (int) self::pdo()->query($sql)->fetchColumn();
        self::assertSame(5, $q("SELECT COUNT(*) FROM rentals WHERE status = 'aktif'"));
        self::assertSame(5, $q("SELECT COUNT(*) FROM units WHERE status = 'disewa'"));
        self::assertSame(1, $q('SELECT COUNT(*) FROM renters WHERE blacklisted = 1'));
        self::assertSame(1, $q("SELECT COUNT(*) FROM renters WHERE verification = 'perlu_cek_manual'"));
        $limit = $this->clock->now()->modify('-31 days')->format('Y-m-d H:i:s');
        self::assertSame(0, $q("SELECT COUNT(*) FROM rentals WHERE status = 'selesai' AND start_at < '{$limit}'"));
        self::assertSame(0, $q("SELECT COUNT(*) FROM renters WHERE nik_masked NOT REGEXP '^[0-9]{4}[*]{8}[0-9]{4}$'"));
    }

    public function testSeededAdminCanLogIn(): void
    {
        (new Seeder(self::pdo(), self::KEY, $this->clock))->run('sandi-demo-uji');
        $res = $this->request('POST', '/login', [
            'email' => Seeder::ADMIN_EMAIL, 'password' => 'sandi-demo-uji', '_csrf' => $this->app()->csrf()->token(),
        ]);
        self::assertSame(303, $res->status);
    }
}
